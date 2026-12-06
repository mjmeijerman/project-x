"""Identity checks: login, the second factor, sessions, CSRF, impersonation.

    python3 sessions.py /tmp/pw/admin.json

The admin cookie jar is the one panel_login.mjs wrote; everything else starts from
nothing, the way an outsider starts.
"""
import json
import re
import sys
import time
from urllib.parse import urlparse

import requests

from lib import BASE, Client, fresh_code, totp

ANNA = ("anna@example.com", "Anna-Pentest-2026!")
ANNA_TOTP = "PTFS2KQWHUR6CQHQZRXT5VJEWDNO6CKF"


def admin_session(storage_state: str) -> requests.Session:
    state = json.load(open(storage_state))
    http = requests.Session()
    host = urlparse(BASE).hostname
    for cookie in state["cookies"]:
        http.cookies.set(cookie["name"], cookie["value"], domain=host, path=cookie["path"])
    return http


def sentence(response: requests.Response) -> str:
    """The one line a person reads back: whatever the form's error block says."""
    text = re.sub(r"<[^>]+>", " ", response.text)
    return re.sub(r"\s+", " ", text).strip()[:200]


def login(report: dict) -> None:
    # 1. Password only, no second factor: the session must not be usable yet.
    client = Client()
    before = client.http.cookies.get("laravel-session")
    response = client.post("/login", {"email": ANNA[0], "password": ANNA[1]})
    after = client.http.cookies.get("laravel-session")
    report["login redirects to"] = response.headers.get("Location")
    report["session id changed on password"] = before != after
    report["learner page before factor"] = client.status("/mijn-cursussen")

    # 2. A spent step is refused: the same six digits twice is not two sign-ins.
    code = totp(ANNA_TOTP)
    first = client.post("/twee-factor", {"code": code}, token_from="/twee-factor")
    second = client.post("/twee-factor", {"code": code}, token_from="/twee-factor")
    report["totp first use"] = (first.status_code, first.headers.get("Location"))
    report["totp replay of the same step"] = (second.status_code, second.headers.get("Location"))

    # 3. A wrong code on a fresh window is a retry, not a session.
    client = Client()
    client.post("/login", {"email": ANNA[0], "password": ANNA[1]})
    wrong = client.post("/twee-factor", {"code": "000000"}, token_from="/twee-factor")
    report["wrong code answer"] = (wrong.status_code, wrong.headers.get("Location"))


def enumeration(report: dict) -> None:
    # Known and unknown address, same question, same answer: no account oracle.
    bodies = {}
    for address in ("anna@example.com", "nobody@example.com"):
        client = Client()
        response = client.post("/wachtwoord-vergeten", {"email": address})
        bodies[address] = (response.status_code, response.headers.get("Location"), len(response.text))
    report["reset oracle known vs unknown"] = bodies

    # Five wrong passwords for one address, then the sixth: the throttle sentence.
    client = Client()
    answers = []
    for attempt in range(7):
        response = client.post("/login", {"email": "anna@example.com", "password": f"wrong-{attempt}"})
        answers.append(sentence(response))
    report["login after 7 wrong passwords"] = answers[-1][:120]

    # A different address from the same client is a fresh bucket or not: the count is
    # per address and ip, so one ip can walk ten thousand accounts five times each.
    other = client.post("/login", {"email": "bram@example.com", "password": "wrong"})
    report["second address same ip after lockout"] = sentence(other)[:120]

    # Wrong password for an unknown address says the same thing as for a known one.
    client = Client()
    unknown = client.post("/login", {"email": "nobody@example.com", "password": "wrong"})
    report["unknown address, wrong password"] = sentence(unknown)[:120]


def csrf(report: dict) -> None:
    client = Client()
    client.get("/login")
    response = client.http.post(BASE + "/login", data={"email": ANNA[0], "password": ANNA[1]}, allow_redirects=False)
    report["login without _token"] = response.status_code

    client = Client()
    response = client.http.post(BASE + "/wachtwoord-vergeten", data={"email": ANNA[0]}, allow_redirects=False)
    report["reset request without _token"] = response.status_code


def impersonation(report: dict, storage_state: str) -> None:
    admin = admin_session(storage_state)
    panel = admin.get(BASE + "/admin/trainees", timeout=20)
    report["admin sees trainees page"] = panel.status_code

    # The panel action is a Livewire call; the route underneath is a plain POST, and a
    # POST is what a borrowed session is made of. The token comes from any panel page.
    token = re.search(r'name="csrf-token" content="([^"]+)"', panel.text)
    headers = {"X-CSRF-TOKEN": token.group(1)} if token else {}
    trainee = "00000000-0000-4000-8000-0000000b0002"  # bram, a different learner
    started = admin.post(BASE + f"/beheerder/inloggen-als/{trainee}", headers=headers, allow_redirects=False)
    report["impersonation start"] = (started.status_code, started.headers.get("Location"))
    report["learner page as impersonator"] = admin.get(BASE + "/mijn-cursussen", allow_redirects=False).status_code
    report["panel while impersonating"] = admin.get(BASE + "/admin", allow_redirects=False).status_code
    report["admin api while impersonating"] = admin.get(BASE + "/admin/outbox", allow_redirects=False).status_code

    # PW-04: the safe method is refused, and the write is the POST the panel's own button
    # makes - the same token, one method later, has to end the borrow.
    stopped = admin.get(BASE + "/beheerder/terug-naar-beheer", allow_redirects=False)
    report["impersonation stop (GET)"] = (
        stopped.status_code, stopped.headers.get("Allow", ""), stopped.headers.get("Location", ""),
    )
    # A fresh token: ending the borrow is a write, and the page the borrow is answered on
    # (the learner's own, while it lasts) is where the form's token comes from.
    # The banner's form carries the token as a hidden field (@csrf), not as a meta tag:
    # the learner shell has no Filament topbar to read one from.
    borrowed = admin.get(BASE + "/mijn-cursussen", allow_redirects=False)
    fresh = re.search(r'name="_token"\s+value="([^"]+)"', borrowed.text)
    ended = admin.post(
        BASE + "/beheerder/terug-naar-beheer",
        {"_token": fresh.group(1)} if fresh else {},
        allow_redirects=False,
    )
    report["impersonation stop (POST)"] = (ended.status_code, ended.headers.get("Location"))
    after = admin.get(BASE + "/admin", allow_redirects=False)
    report["panel after the POST"] = (after.status_code, after.headers.get("Location", ""))


def main(storage_state: str) -> None:
    report: dict = {}
    login(report)
    enumeration(report)
    csrf(report)
    impersonation(report, storage_state)
    for key, value in report.items():
        print(f"{key}: {value}")


if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else "/tmp/pw/admin.json")
