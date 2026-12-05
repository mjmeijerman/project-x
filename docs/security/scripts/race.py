"""Races: the same fact submitted twice at the same instant, and what survives.

    python3 race.py

Three of them, each bounded to eight requests:

    invitation   one link, eight passwords, at once - how many accounts exist after it
    enrolment    one learner and one course, eight times at once - how many rows
    outbox       the relay run twice at once - does the subject end up handled twice

The first is a security boundary (a link is single-use), the second is the PW-01 finding
from the first pass, and the third is the claim ADR-0003 makes about re-delivery.
"""
import re
import subprocess
from concurrent.futures import ThreadPoolExecutor

import requests

from lib import ANNA, A, Client, mails

COURSE = "00000000-0000-4000-8000-00000000c001"
API = {"Accept": "application/json", "Content-Type": "application/json"}


def stack(*args: str) -> str:
    import os
    here = os.path.dirname(os.path.abspath(__file__))
    result = subprocess.run([f"{here}/stack.sh", *args], capture_output=True, text=True, timeout=300)
    return (result.stdout + result.stderr).strip()


def sql(query: str) -> str:
    import os
    here = os.path.dirname(os.path.abspath(__file__))
    result = subprocess.run(
        ["docker", "compose", "-p", "vakproef-pentest", "-f", f"{here}/compose.pentest.yml",
         "exec", "-T", "mariadb", "mariadb", "-uvakproef", "-pvakproef", "vakproef", "-N", "-B", "-e", query],
        capture_output=True, text=True, timeout=120)
    return result.stdout.strip()


def invitation_race() -> None:
    print("== one invitation link, eight passwords, submitted at the same instant")
    token = None
    for mail in mails("carlijn@example.com"):
        found = re.search(r"/uitnodiging/([0-9a-f]{64})", (mail.get("Text") or "") + (mail.get("HTML") or ""))
        if found:
            token = found.group(1)
    if token is None:
        print("no invitation mail for carlijn; skipped")
        return

    def accept(index: int) -> tuple[int, str]:
        client = Client()
        page = client.get(f"/uitnodiging/{token}").text
        match = re.search(r'name="_token"\s+value="([^"]+)"', page)
        if match is None:
            return 0, "no form"
        response = client.post(f"/uitnodiging/{token}", {
            "_token": match.group(1),
            "password": f"Race-Chosen-{index}-2026!",
            "password_confirmation": f"Race-Chosen-{index}-2026!",
        })
        return response.status_code, response.headers.get("Location", "-")

    with ThreadPoolExecutor(max_workers=8) as pool:
        results = list(pool.map(accept, range(8)))
    accepted = [r for r in results if r[0] == 302]
    print("the 500s are a lost update in MariaDB (SQLSTATE 1020) surfacing as a server error:")
    print("  ", " ".join(stack("logs", "app").splitlines()[-1:])[:160])
    print(f"answers: {[r[0] for r in results]}")
    print(f"accepted: {len(accepted)} of 8 -> {'one account, one winner' if len(accepted) <= 1 else 'MORE THAN ONE ACCEPTANCE'}")
    print("accounts for carlijn:", sql("select count(*) from trainees where email = 'carlijn@example.com';"))


def enrollment_race() -> None:
    print("== one learner, one course, eight enrolments at the same instant (PW-01)")
    # A learner enrols themselves; the panel's own door is the invitation. A learner token
    # is what the API is for here (the admin token answered 403 to all eight, which is the
    # authorisation rule working, not a race).
    out = stack("exec", "php", "artisan", "vakproef:api-token", ANNA[0], "--trainee")
    token = ""
    for line in out.splitlines():
        if "|" in line and len(line.strip()) > 30:
            token = line.strip()
    if not token:
        print("could not mint a learner token; skipped")
        return
    course = "00000000-0000-4000-8000-00000000c002"
    before = int(sql(f"select count(*) from enrollments where learner_id = '{ANNA_ID}' "
                     f"and course_id = '{course}';") or 0)

    def enrol(_index: int) -> int:
        response = requests.post(f"{A}/enrollments", headers={**API, "Authorization": f"Bearer {token}"},
                                 json={"learner_id": ANNA_ID, "learner_name": "Anna", "course_id": course},
                                 timeout=20, allow_redirects=False)
        return response.status_code

    with ThreadPoolExecutor(max_workers=8) as pool:
        statuses = list(pool.map(enrol, range(8)))
    after = int(sql(f"select count(*) from enrollments where learner_id = '{ANNA_ID}' "
                    f"and course_id = '{course}';") or 0)
    print("statuses:", {code: statuses.count(code) for code in sorted(set(statuses))})
    print(f"rows for this learner and course: {before} -> {after} (added {after - before})")
    print("unique index on (learner_id, course_id):",
          sql("show index from enrollments where Column_name in ('learner_id','course_id');") or "none")


ANNA_ID = "00000000-0000-4000-8000-0000000b0001"


def outbox_race() -> None:
    print("== the outbox relay, twice at once: is a fact handled twice?")
    before = sql("select status, count(*) from outbox_messages group by status;")
    print("outbox by status before:", before.replace("\n", " | "))

    def relay(name: str) -> str:
        return stack("exec", "php", "artisan", name, "--limit=100")[-160:]

    with ThreadPoolExecutor(max_workers=2) as pool:
        both = list(pool.map(relay, ("outbox:relay", "outbox:relay")))
    for line in both:
        print(" relay:", " ".join(line.split())[:120])
    after = sql("select status, count(*) from outbox_messages group by status;")
    print("outbox by status after:", after.replace("\n", " | "))
    print("events handled more than once (same event_id twice):",
          sql("select event_id, count(*) from outbox_messages group by event_id having count(*) > 1;") or "none")
    print("the same fact handled twice shows up as two certificates for one enrolment:",
          sql("select enrollment_id, count(*) from certificates group by enrollment_id having count(*) > 1;")
          or "none")


if __name__ == "__main__":
    invitation_race()
    enrollment_race()
    outbox_race()
