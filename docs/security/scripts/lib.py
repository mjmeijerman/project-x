"""Shared helpers for the pentest scripts in docs/security/scripts/.

Nothing here is application code: it is the harness the report's reproductions run
through, so a reader can rerun a finding with one command instead of a browser.

Standard library plus `requests`; the host runs no PHP.
"""

from __future__ import annotations

import base64
import hashlib
import hmac
import re
import struct
import time

import requests

BASE = "http://127.0.0.1:3420"
MAILPIT = "http://127.0.0.1:3424"


def totp(secret_b32: str, at: float | None = None, digits: int = 6, period: int = 30) -> str:
    """RFC 6238 / RFC 4226, the same arithmetic any authenticator app does."""
    key = base64.b32decode(secret_b32.upper() + "=" * (-len(secret_b32) % 8))
    counter = int((at if at is not None else time.time()) // period)
    digest = hmac.new(key, struct.pack(">Q", counter), hashlib.sha1).digest()
    offset = digest[-1] & 0x0F
    code = struct.unpack(">I", digest[offset : offset + 4])[0] & 0x7FFFFFFF
    return str(code % 10**digits).zfill(digits)


def fresh_code(secret_b32: str) -> str:
    """The code of the step that has not started yet.

    The application spends a TOTP step once it is used (config/two_factor.php), so a
    script that re-runs reuses a spent code and reads as "wrong code". Waiting for the
    next window is the same wait a person has.
    """
    now = time.time()
    wait = 30 - (now % 30) + 1
    time.sleep(wait)
    return totp(secret_b32)


class Client:
    """One browser: a cookie jar, a CSRF token read off the page, and no retries."""

    def __init__(self, base: str = BASE) -> None:
        self.base = base
        self.http = requests.Session()
        self.http.max_redirects = 10

    def get(self, path: str, **kw) -> requests.Response:
        return self.http.get(self.base + path, timeout=20, **kw)

    def token(self, path: str) -> str:
        body = self.get(path).text
        found = re.search(r'name="_token"\s+value="([^"]+)"', body)
        if not found:
            raise RuntimeError(f"no _token on {path}")
        return found.group(1)

    def post(self, path: str, data: dict, token_from: str | None = None, **kw) -> requests.Response:
        payload = dict(data)
        payload.setdefault("_token", self.token(token_from or path))
        return self.http.post(self.base + path, data=payload, timeout=20, allow_redirects=False, **kw)

    def status(self, path: str) -> int:
        return self.get(path, allow_redirects=False).status_code


def mails(to: str | None = None) -> list[dict]:
    """The mail catcher's inbox, newest first."""
    listing = requests.get(f"{MAILPIT}/api/v1/messages?limit=100", timeout=20).json()
    out = []
    for summary in listing["messages"]:
        body = requests.get(f"{MAILPIT}/api/v1/message/{summary['ID']}", timeout=20).json()
        body["_to"] = (summary.get("To") or [{}])[0].get("Address", "")
        out.append(body)
    return [m for m in out if to is None or m["_to"] == to]


def invitation_token(email: str) -> str:
    for mail in mails(email):
        found = re.search(r"/uitnodiging/([0-9a-f]{64})", mail.get("Text") or mail.get("HTML") or "")
        if found:
            return found.group(1)
    raise RuntimeError(f"no invitation mail for {email}")
