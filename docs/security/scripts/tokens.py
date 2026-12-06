"""The JSON API: abilities, ownership, revocation, expiry and the budget.

    ADMIN_TOKEN=... TRAINEE_TOKEN=... EXPIRED_TOKEN=... REVOKED_TOKEN=... \
        python3 tokens.py

Tokens come from the shell, one command each (docs/api.md):

    php artisan vakproef:api-token admin@markmeijerman.eu
    php artisan vakproef:api-token anna@example.com --trainee

An expired token is a row with `expires_at` in the past; a revoked one is a row that was
deleted. Both are made by the harness, not by this script, and the report says how.
"""
import os

import requests

from lib import BASE

ANNA = "00000000-0000-4000-8000-0000000b0001"
BRAM = "00000000-0000-4000-8000-0000000b0002"
ANNA_COURSE = "00000000-0000-4000-8000-00000000c001"
COURSE_B = "00000000-0000-4000-8000-00000000c002"

JSON = {"Content-Type": "application/json", "Accept": "application/json"}


def call(method: str, path: str, token: str | None = None, body: dict | None = None, accept: bool = True):
    headers = dict(JSON) if accept else {}
    if token:
        headers["Authorization"] = f"Bearer {token}"
    return requests.request(method, BASE + path, headers=headers, json=body, timeout=20, allow_redirects=False)


def main() -> None:
    admin = os.environ.get("ADMIN_TOKEN", "")
    trainee = os.environ.get("TRAINEE_TOKEN", "")
    out = {}

    out["no token, json"] = call("GET", f"/courses/{ANNA_COURSE}").status_code
    out["no token, no accept header"] = call("GET", f"/courses/{ANNA_COURSE}", accept=False).status_code
    # PW-05, on the route that was the finding: the answer has to be 401 and not the
    # web's 302 to /login, and it has to be that from a boot with a cached route table
    # (the image runs `route:cache`, so bootstrap/cache/routes-v7.php is what boots -
    # a middleware added at the bottom of routes/api.php never runs there).
    bare = call("POST", "/enrollments", None, {"learner_id": ANNA, "learner_name": "Anna", "course_id": ANNA_COURSE}, accept=False)
    out["no token, POST /enrollments, no accept header"] = (
        bare.status_code,
        bare.headers.get("Location", ""),
        bare.headers.get("Content-Type", ""),
    )
    out["invented token"] = call("GET", f"/courses/{ANNA_COURSE}", token="1|" + "a" * 40).status_code
    out["expired token"] = call("GET", f"/courses/{ANNA_COURSE}", token=os.environ.get("EXPIRED_TOKEN", "")).status_code
    out["revoked token"] = call("GET", f"/courses/{ANNA_COURSE}", token=os.environ.get("REVOKED_TOKEN", "")).status_code

    # Ability before identity: a learner token may not write a course at all.
    out["learner token creates course"] = call(
        "POST", "/courses", trainee, {"code": "PW-API-1", "title": "pentest"}
    ).status_code
    # Scope, then policy: an admin token without the ability is refused by the ability.
    out["admin token without enrollments:write"] = call(
        "POST", "/enrollments", admin, {"learner_id": ANNA, "learner_name": "Anna", "course_id": ANNA_COURSE}
    ).status_code
    # A learner token naming somebody else: 403, and the payload is what says so.
    out["learner enrolls somebody else"] = call(
        "POST", "/enrollments", trainee, {"learner_id": BRAM, "learner_name": "Bram", "course_id": ANNA_COURSE}
    ).status_code
    # A learner completing a lesson in an enrollment that is not theirs: 404, not 403.
    out["complete lesson in a foreign enrollment"] = call(
        "POST", f"/enrollments/{BRAM}/lessons/{BRAM}", trainee
    ).status_code
    # Reading a course is open to both account kinds, but not to a stranger.
    out["learner reads a course"] = call("GET", f"/courses/{ANNA_COURSE}", trainee).status_code

    # PW-01, from the API side: one learner, one course, twice. The second answer is the
    # rule, not a row; count.py reads the table behind it.
    out["enrol the same course twice (first)"] = call(
        "POST", "/enrollments", trainee, {"learner_id": ANNA, "learner_name": "Anna", "course_id": COURSE_B}
    ).status_code
    out["enrol the same course twice (second)"] = call(
        "POST", "/enrollments", trainee, {"learner_id": ANNA, "learner_name": "Anna", "course_id": COURSE_B}
    ).status_code

    # PW-09: a course id that was never published. 409 course_not_published named the wrong
    # state; 404 is the answer the finding asked for.
    unknown = call(
        "POST", "/enrollments", trainee,
        {"learner_id": ANNA, "learner_name": "Anna", "course_id": "00000000-0000-4000-8000-00000000dead"},
    )
    out["enrol in a course that does not exist"] = (unknown.status_code, (unknown.json() or {}).get("state"))

    # The budget: an address without a token gets 20 a minute, then 429.
    codes = [call("GET", f"/courses/{ANNA_COURSE}").status_code for _ in range(24)]
    out["anonymous budget"] = (codes.count(200), codes[-1])
    out["retry-after header"] = requests.get(BASE + f"/courses/{ANNA_COURSE}", timeout=20).headers.get("Retry-After")

    for key, value in out.items():
        print(f"{key}: {value}")


if __name__ == "__main__":
    main()
