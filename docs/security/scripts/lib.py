"""Shared helpers for the pentest scripts in docs/security/scripts/.

Nothing here is application code: it is the harness the report's reproductions run
through, so a reader can rerun a finding with one command instead of a browser.

Four addresses, because the report asks four different questions:

    A       http://127.0.0.1:3420   instance A, plain HTTP, as it ships
    TLS     https://127.0.0.1:3428  instance A behind a TLS-terminating proxy
    CLOCK   http://127.0.0.1:3429   instance A's twin, php-fpm's clock moved
    B       http://127.0.0.1:3426   the second customer: same image, other database

Standard library plus `requests`; the host runs no PHP.
"""

from __future__ import annotations

import base64
import hashlib
import hmac
import json
import os
import re
import struct
import time
from urllib.parse import urlparse

import requests

# The ports follow the block delegate assigns; the environment wins so a reader with
# another block does not have to edit this file. Every address is overridable for the
# same reason: stack.sh takes APP_PORT and friends, and a harness whose scripts ignore
# what the stack was told to bind measures the wrong process.
A = os.environ.get("PENTEST_A", "http://127.0.0.1:3420")
TLS = os.environ.get("PENTEST_TLS", "https://127.0.0.1:3428")
CLOCK = os.environ.get("PENTEST_CLOCK", "http://127.0.0.1:3429")
B = os.environ.get("PENTEST_B", "http://127.0.0.1:3426")

MAILPIT = os.environ.get("PENTEST_MAILPIT", "http://127.0.0.1:3424")
MAILPIT_B = os.environ.get("PENTEST_MAILPIT_B", "http://127.0.0.1:3425")

BASE = A

ANNA = ("anna@example.com", "Anna-Pentest-2026!")
ANNA_TOTP = "PTFS2KQWHUR6CQHQZRXT5VJEWDNO6CKF"
BRAM_TOTP = "M6REL4SMFHHG6ETBMKJFWCI7UE2XPVNA"

# The identifiers the browser journey's fixtures are pinned to (E2eSeeder).
COURSE_A = "00000000-0000-4000-8000-00000000c001"
COURSE_B = "00000000-0000-4000-8000-00000000c002"
ANNA_ID = "00000000-0000-4000-8000-0000000b0001"
BRAM_ID = "00000000-0000-4000-8000-0000000b0002"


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

    def __init__(self, base: str = BASE, verify: bool = False) -> None:
        self.base = base
        self.verify = verify
        self.http = requests.Session()
        self.http.max_redirects = 10

    def get(self, path: str, **kw) -> requests.Response:
        kw.setdefault("verify", self.verify)
        return self.http.get(self.base + path, timeout=20, **kw)

    def page_token(self, path: str = "/login") -> str:
        body = self.get(path).text
        for pattern in (r'name="_token"\s+value="([^"]+)"', r'name="csrf-token"\s+content="([^"]+)"'):
            found = re.search(pattern, body)
            if found:
                return found.group(1)
        raise RuntimeError(f"no _token on {path}")

    def post(self, path: str, data: dict, token_from: str | None = None, **kw) -> requests.Response:
        payload = dict(data)
        payload.setdefault("_token", self.page_token(token_from or path))
        kw.setdefault("verify", self.verify)
        return self.http.post(self.base + path, data=payload, timeout=20, allow_redirects=False, **kw)

    def status(self, path: str, **kw) -> int:
        return self.get(path, allow_redirects=False, **kw).status_code


def session(base: str = BASE, verify: bool = False) -> Client:
    return Client(base, verify)


def admin_session(storage_state: str = "/tmp/pw/admin.json", base: str = BASE) -> requests.Session:
    """The panel cookie jar panel_login.mjs wrote, replayed with plain requests."""
    state = json.load(open(storage_state))
    http = requests.Session()
    host = urlparse(base).hostname
    for cookie in state["cookies"]:
        http.cookies.set(cookie["name"], cookie["value"], domain=host, path=cookie["path"])
    return http


def mails(to: str | None = None, catcher: str = MAILPIT) -> list[dict]:
    """The mail catcher's inbox, newest first."""
    listing = requests.get(f"{catcher}/api/v1/messages?limit=100", timeout=20).json()
    out = []
    for summary in listing["messages"]:
        body = requests.get(f"{catcher}/api/v1/message/{summary['ID']}", timeout=20).json()
        body["_to"] = (summary.get("To") or [{}])[0].get("Address", "")
        body["_created"] = summary.get("Created", "")
        out.append(body)
    return [m for m in out if to is None or m["_to"] == to]


def link_in(mail: dict, pattern: str) -> str | None:
    text = (mail.get("Text") or "") + (mail.get("HTML") or "")
    found = re.search(pattern, text)
    return found.group(0) if found else None


def invitation_token(email: str, catcher: str = MAILPIT) -> str:
    for mail in mails(email, catcher):
        found = re.search(r"/uitnodiging/([0-9a-f]{64})", mail.get("Text") or mail.get("HTML") or "")
        if found:
            return found.group(1)
    raise RuntimeError(f"no invitation mail for {email}")


def anna_login(base: str = BASE, verify: bool = False) -> Client:
    """A signed-in learner on `base`: the password step and a fresh TOTP window."""
    client = Client(base, verify)
    client.post("/login", {"email": ANNA[0], "password": ANNA[1]})
    client.post("/twee-factor", {"code": fresh_code(ANNA_TOTP)}, token_from="/twee-factor")
    return client
