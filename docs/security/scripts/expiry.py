"""Tokens and sessions that are genuinely past their boundary, without a mocked clock.

    python3 expiry.py

`stack.sh up` starts a twin of instance A (docs/security/scripts/Dockerfile.clock) whose
php-fpm is LD_PRELOADed with libfaketime: the same image, the same database, the same
Redis, one moved clock. This script mints each artefact on the honest container and
redeems it on the moved one, so the refusal comes from the application's own comparison:

    48 hours   an invitation link
    60 minutes a password-reset link
    120 minutes an idle session
    90 days    an API token
    30 seconds a TOTP step

Each check has a control at a time the artefact should still work, because "refused" on
its own does not say the artefact was valid to begin with.
"""
import re
import subprocess
import sys
import time

import requests

from lib import ANNA, ANNA_TOTP, A, CLOCK, Client, fresh_code, mails, totp

API_JSON = {"Accept": "application/json", "Content-Type": "application/json"}
COURSE = "00000000-0000-4000-8000-00000000c001"


def redis_cli(*args: str) -> str:
    here = __file__.rsplit("/", 1)[0]
    result = subprocess.run(
        ["docker", "compose", "-p", "vakproef-pentest", "-f", f"{here}/compose.pentest.yml",
         "exec", "-T", "redis", "redis-cli", *args],
        capture_output=True, text=True, timeout=120)
    return (result.stdout + result.stderr).strip()


def session_ttl() -> list[tuple[str, int]]:
    """Every session key in the shared Redis, with the seconds it has left.

    The idle deadline is not a comparison inside the application: Laravel's session
    store expires a session when the store drops it, so the number that matters lives in
    Redis. This is where it is read.
    """
    # Laravel prefixes session keys with the Redis client prefix and nothing else, so the
    # name is not the way to find them; the two-hour TTL is.
    pairs = [(key, int(redis_cli("TTL", key) or -1)) for key in redis_cli("--scan").splitlines() if key]
    return [pair for pair in pairs if 6000 <= pair[1] <= 7400]


def stack(*args: str) -> str:
    here = __file__.rsplit("/", 1)[0]
    result = subprocess.run([f"{here}/stack.sh", *args], capture_output=True, text=True, timeout=300)
    return (result.stdout + result.stderr).strip()


def clock(offset: str) -> None:
    out = stack("clock", offset)
    print(f"clock {offset}: {out.rsplit('clock: ', 1)[-1]}")


def api(token: str, base: str = A) -> tuple[int, str]:
    response = requests.get(f"{base}/courses/{COURSE}", headers={**API_JSON, "Authorization": f"Bearer {token}"},
                            timeout=20, allow_redirects=False)
    body = re.sub(r"\s+", " ", response.text)[:120]
    return response.status_code, body


def mint_token() -> str:
    out = stack("exec", "php", "artisan", "vakproef:api-token", ANNA[0], "--trainee")
    found = re.search(r"\b(\d+\|[A-Za-z0-9]{20,})\b", out)
    if found is None:
        raise RuntimeError(f"no token in artisan output: {out[-300:]}")
    return found.group(1)


def invitation() -> str:
    """A fresh invitation link for daan, minted by the unauthenticated resend route."""
    client = Client()
    before = mails("daan@example.com")
    client.post("/uitnodiging/opnieuw", {"email": "daan@example.com"}, token_from="/login")
    after = mails("daan@example.com")
    for mail in after[: len(after) - len(before)]:
        found = re.search(r"/uitnodiging/([0-9a-f]{64})", (mail.get("Text") or "") + (mail.get("HTML") or ""))
        if found:
            return found.group(1)
    raise RuntimeError("no invitation mail arrived")


def reset_link(address: str = "bram@example.com", tries: int = 8) -> str:
    """A reset link for `address`, waiting out the one-a-minute throttle if it is full.

    The throttle is keyed per address (`config/auth.php`, 60 seconds), so a harness that
    runs twice in a minute has to wait the way a person would - and asking is the only
    way to know, since the answer is identical either way.
    """
    for attempt in range(tries):
        if attempt == 3:
            # Five asks per address per hour is the rule (RequestPasswordResetController),
            # and this harness has spent them on earlier runs. Clearing the cache store the
            # limiter lives in resets that budget and nothing else; waiting an hour between
            # runs is not a harness.
            print("reset budget spent on earlier runs, clearing the rate limiter's store")
            stack("exec", "php", "artisan", "cache:clear")
        client = Client()
        before = mails(address)
        client.post("/wachtwoord-vergeten", {"email": address}, token_from="/wachtwoord-vergeten")
        after = mails(address)
        for mail in after[: len(after) - len(before)]:
            found = re.search(r"/wachtwoord-herstellen/([0-9a-f]+)", (mail.get("Text") or "") + (mail.get("HTML") or ""))
            if found:
                return found.group(1)
        time.sleep(11)
    raise RuntimeError("no reset mail arrived")


def learner_session() -> Client:
    """A signed-in learner whose session lives in the shared Redis."""
    client = Client(A)
    client.post("/login", {"email": ANNA[0], "password": ANNA[1]})
    client.post("/twee-factor", {"code": fresh_code(ANNA_TOTP)}, token_from="/twee-factor")
    return client


def invitation_state(token: str, base: str = A) -> str:
    """What the link says: the form ("choose a password") or the problem page.

    Refusal is a page, not a status code - the invitation controller answers 200 with
    "Deze uitnodiging is verlopen" - so the check is the sentence a person reads.
    """
    body = requests.get(f"{base}/uitnodiging/{token}", timeout=20).text
    if 'name="password"' in body:
        return "the form opens"
    if "verlopen" in body:
        return 'refused: "Deze uitnodiging is verlopen"'
    return "some other page: " + re.sub(r"\s+", " ", re.sub(r"<[^>]+>", " ", body))[:80]


def redeem_invitation(token: str, base: str = A) -> str:
    """The same click, with a password typed in: does the expired link still activate?"""
    client = Client(base)
    page = client.get(f"/uitnodiging/{token}").text
    match = re.search(r'name="_token"\s+value="([^"]+)"', page)
    if match is None:
        return "no form on the page at all"
    response = client.post(f"/uitnodiging/{token}", {"password": "Chosen-By-Pentest-2026!",
                                                    "password_confirmation": "Chosen-By-Pentest-2026!",
                                                    "_token": match.group(1)})
    body = response.text
    return f"{response.status_code} " + ("activated" if response.status_code == 302 else
                                         "refused" if "verlopen" in body else "other")


def reset_state(token: str, base: str = A) -> str:
    """Whether the reset form is offered, and what the token handler says afterwards."""
    client = Client(base)
    page = client.get(f"/wachtwoord-herstellen/{token}").text
    offered = 'name="password"' in page
    match = re.search(r'name="_token"\s+value="([^"]+)"', page)
    if match is None:
        return f"form offered: {offered}, no _token"
    response = client.post(f"/wachtwoord-herstellen/{token}", {
        "_token": match.group(1),
        "password": "Chosen-By-Pentest-2026!",
        "password_confirmation": "Chosen-By-Pentest-2026!",
    })
    sentences = re.findall(r"(invalid|ongeldig|verlopen|expired|Token)", page + response.text, re.I)
    return f"form offered: {offered}, submit -> {response.status_code} {response.headers.get('Location')}, words: {sorted(set(sentences))}"


def replay_session(client: Client, base: str) -> int:
    """The same cookie jar, pointed at the other container."""
    return requests.get(base + "/mijn-cursussen", cookies=client.http.cookies, timeout=20,
                        allow_redirects=False).status_code


def challenge_on(base: str) -> Client:
    """A half-finished sign-in on `base`: the password step done, the code not yet."""
    client = Client(base)
    client.post("/login", {"email": ANNA[0], "password": ANNA[1]})
    return client


def main() -> None:
    token = mint_token()
    invite = invitation()
    reset = reset_link()
    session = learner_session()

    print("== the artefacts, at the honest clock")
    print("api token:", api(token))
    print("invitation:", invitation_state(invite), "| reset:", reset_state(reset))
    print("learner session:", replay_session(session, A), "(200 = signed in, 302 = refused)")

    clock("+61min")
    print("== +61 minutes: the reset link is past its hour, everything else is not")
    print("reset:", reset_state(reset, CLOCK))
    print("invitation (control, 48h):", invitation_state(invite, CLOCK))
    print("session: measured at the store below, because the store holds the deadline")

    print("== the idle session: whose clock decides when it ends?")
    sessions = sorted(session_ttl(), key=lambda pair: pair[1], reverse=True)
    print("session keys in Redis:", sessions[:4])
    if sessions:
        before = replay_session(session, A)
        for key, _ttl in sessions:
            redis_cli("DEL", key)
        print(f"same cookie before the keys were dropped: {before}, after: {replay_session(session, A)}")

    clock("+49h")
    print("== +49 hours: the invitation link is past its 48 hours")
    print("invitation:", invitation_state(invite, CLOCK))
    print("invitation, accepted anyway:", redeem_invitation(invite, CLOCK))
    print("token (control, 90d):", api(token, CLOCK))

    clock("+60s")
    print("== +60 seconds: a TOTP step the honest clock calls valid, submitted to a clock a minute later")
    # The half-finished sign-in and the code are made *now*, on the moved clock's own
    # login page, so the only thing out of date at submission is the step the code
    # belongs to.
    ahead = challenge_on(CLOCK)
    code = totp(ANNA_TOTP, at=time.time() - 60)
    moved = ahead.post("/twee-factor", {"code": code}, token_from="/twee-factor")
    print("code for T-60s, submitted at T+60s:", moved.status_code, moved.headers.get("Location", "-"))
    # The control has to be computed for the clock the *application* is on, which is
    # sixty seconds ahead of this process: a code for "now" is two steps too old there.
    print("control, a code for the moved clock's own step:",
          ahead.post("/twee-factor", {"code": totp(ANNA_TOTP, at=time.time() + 60)}, token_from="/twee-factor")
          .headers.get("Location", "-"), "(302 to /mijn-cursussen is the accepted answer)")

    clock("+89d")
    print("== +89 days: the token is still inside its ninety days")
    print("api token:", api(token, CLOCK))

    clock("+91d")
    print("== +91 days: the token is past its ninety days")
    print("api token:", api(token, CLOCK))

    clock("+0d")
    print("== back to the honest clock")
    print("api token:", api(token, CLOCK))


if __name__ == "__main__":
    sys.exit(main())
