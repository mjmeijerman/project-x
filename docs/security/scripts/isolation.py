"""Two instances, one customer each: nothing from A means anything in B.

    python3 isolation.py

ADR-0004 says customers cannot see each other's data because they are not in one
database. That is a claim about *relevance*, not about a filter: the test is that every
artefact instance A hands out is meaningless to instance B, which runs the same image
with its own database, Redis and Mailpit on its own ports.

Offered: a session cookie, an API token, an invitation link, a certificate number, an
uploaded brand file, and a password-reset token.
"""
import os
import hashlib
import re
import subprocess

import requests

from lib import ANNA, A, B, Client, MAILPIT, MAILPIT_B, anna_login, mails


def sql(query: str) -> str:
    here = os.path.dirname(os.path.abspath(__file__))
    result = subprocess.run(
        ["docker", "compose", "-p", "vakproef-pentest", "-f", f"{here}/compose.pentest.yml",
         "exec", "-T", "mariadb", "mariadb", "-uvakproef", "-pvakproef", "vakproef", "-N", "-B", "-e", query],
        capture_output=True, text=True, timeout=120)
    return result.stdout.strip()


def mint_token() -> str:
    here = os.path.dirname(os.path.abspath(__file__))
    out = subprocess.run([f"{here}/stack.sh", "exec", "php", "artisan", "vakproef:api-token", ANNA[0], "--trainee"],
                         capture_output=True, text=True, timeout=180).stdout
    for line in out.splitlines():
        if "|" in line and len(line.strip()) > 30:
            return line.strip()
    return ""


def main() -> None:
    # Signed in the whole way, second factor included: half a session proves nothing about
    # whether a session crosses.
    session = anna_login(A)
    token = mint_token()
    invite = sql("select invitation_token_hash from trainees where email = 'daan@example.com';")
    certificate = sql("select number from certificates limit 1;")
    reset = None
    for mail in mails(ANNA[0]):
        found = re.search(r"/wachtwoord-herstellen/([0-9a-f]+)", (mail.get("Text") or "") + (mail.get("HTML") or ""))
        if found:
            reset = found.group(1)

    print("== instance A on its own")
    print("learner page:", session.status("/mijn-cursussen"))
    print("api with token:", requests.get(f"{A}/courses/00000000-0000-4000-8000-00000000c001",
                                         headers={"Accept": "application/json", "Authorization": f"Bearer {token}"},
                                         timeout=20).status_code)
    print("certificate page:", requests.get(f"{A}/certificates/{certificate}", timeout=20,
                                            allow_redirects=False).status_code if certificate else "no certificate in A")
    # The bytes, not the status: both instances seed the same demo logo under the same
    # name, so a 200 on B says only that B has a file - a digest says whose it is.
    brand_a = hashlib.sha256(requests.get(f"{A}/brand/vakproef1/logo-96.png", timeout=20).content).hexdigest()[:16]
    brand_b = hashlib.sha256(requests.get(f"{B}/brand/vakproef1/logo-96.png", timeout=20).content).hexdigest()[:16]
    print("brand file:", requests.get(f"{A}/brand/vakproef1/logo-96.png", timeout=20).status_code,
          f"digest {brand_a} on A, {brand_b} on B, same file = {brand_a == brand_b}")

    print("== the same artefacts, offered to B")
    print("B is alive:", requests.get(f"{B}/up", timeout=20).status_code,
          "| B admin login:", requests.get(f"{B}/admin/login", timeout=20).status_code)
    print("A's session cookie on B:", requests.get(f"{B}/mijn-cursussen", cookies=session.http.cookies, timeout=20,
                                                    allow_redirects=False).status_code)
    print("A's session cookie on B's admin:", requests.get(f"{B}/admin", cookies=session.http.cookies, timeout=20,
                                                            allow_redirects=False).status_code)
    print("A's API token on B:", requests.get(f"{B}/courses/00000000-0000-4000-8000-00000000c001",
                                              headers={"Accept": "application/json",
                                                       "Authorization": f"Bearer {token}"}, timeout=20).status_code)
    print("A's invitation link on B:", requests.get(f"{B}/uitnodiging/{invite}", timeout=20,
                                                     allow_redirects=False).status_code if invite else "no link")
    print("A's certificate number on B:", requests.get(f"{B}/certificates/{certificate}", timeout=20,
                                                        allow_redirects=False).status_code if certificate else "-")
    print("A's brand file on B:", requests.get(f"{B}/brand/vakproef1/logo-96.png", timeout=20).status_code,
          "- B serves its own seeded file, which is the point: the URL is not an artefact, the bytes are")
    print("A's reset token on B:", requests.get(f"{B}/wachtwoord-herstellen/{reset}", timeout=20,
                                                 allow_redirects=False).status_code if reset else "no reset token")

    print("== the mail catchers are separate too")
    print("mails in A's catcher:", len(mails()), "| in B's:", len(mails(catcher=MAILPIT_B)))
    print("A's catcher is", MAILPIT, "| B's is", MAILPIT_B)


if __name__ == "__main__":
    main()
