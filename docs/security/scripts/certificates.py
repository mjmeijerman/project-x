"""The public certificate page: enumeration, alphabet, throttle and what it prints.

    python3 certificates.py

The page is the only route in the application that answers to a stranger with data in it,
so it is asked the four questions that matter: is an unknown reference told apart from a
known one, is the alphabet enforced before the lookup, does the throttle hold, and what
does a revoked certificate say about the person it belongs to.

The fixtures the report names are made by the harness, because the API has no route that
issues a certificate and the seeders do not mint one:

    mariadb -uvakproef -pvakproef vakproef -e "insert into certificates \\
      (id, number, learner_id, learner_name, course_id, course_title, issued_at, revoked_at, revocation_reason) \\
      values (uuid(), 'CERT-2026-PW01-BCD2', '00000000-0000-4000-8000-0000000b0001', 'Anna de Vries', \\
              '00000000-0000-4000-8000-00000000c001', 'EHBO voor de praktijk', now(), null, null);"
"""
import requests

from lib import BASE

VALID = "CERT-2026-PW01-BCD2"
REVOKED = "CERT-2026-PW02-BCD3"


def main() -> None:
    for label, reference in (
        ("known, valid", VALID),
        ("known, revoked", REVOKED),
        ("lowercase", VALID.lower()),
        ("unknown but well formed", "CERT-2026-ZZZZ-ZZZZ"),
        ("a vowel in the reference", "CERT-2026-PW01-AAAA"),
        ("a legacy numeric reference", "CERT-2026-000123"),
        ("nothing at all", "CERT"),
    ):
        response = requests.get(f"{BASE}/certificates/{reference}", timeout=20, allow_redirects=False)
        robots = response.headers.get("X-Robots-Tag", "")
        body = " ".join(response.text.split())
        name = "Anna de Vries" if "Anna de Vries" in body else ("Bram Jansen" if "Bram Jansen" in body else "")
        reason = "Fraude geconstateerd" if "Fraude" in body else ""
        print(f"{response.status_code} {label}: name={name!r} reason={reason!r} robots={robots!r}")

    # The throttle is 30 a minute per address; a run that has already spent some of the
    # window sees the wall sooner, which is the honest reading of a shared budget.
    codes = [requests.get(f"{BASE}/certificates/{VALID}", timeout=20).status_code for _ in range(31)]
    print("31 requests:", codes.count(200), "x 200,", codes.count(429), "x 429")


if __name__ == "__main__":
    main()
