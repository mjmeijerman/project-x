"""Turn the seeder's invitations into accounts with a known password.

    python3 accounts.py

`stack.sh seed` invites anna, bram, carlijn and daan; it never sets a password, because
that is what the invitation link is for. Every script that signs in as a learner needs
one account that has been through the door a person goes through, so this script clicks
the link the mail catcher received - the same request, the same form, the same redirect.

It is idempotent: an account that already has a password answers "already activated" and
nothing else happens.
"""
import re

import requests

from lib import A, ANNA, mails

PASSWORDS = {"anna@example.com": ANNA[1]}


def invitation_for(email: str) -> str | None:
    for mail in mails(email):
        found = re.search(r"/uitnodiging/([0-9a-f]{64})", (mail.get("Text") or "") + (mail.get("HTML") or ""))
        if found:
            return found.group(1)
    return None


def problem_sentence(body: str) -> str:
    text = re.sub(r"<[^>]+>", " ", body)
    return re.sub(r"\s+", " ", text).strip()[:160]


def activate(email: str, password: str, base: str = A) -> None:
    client = requests.Session()
    token = invitation_for(email)
    if token is None:
        print(f"{email}: no invitation mail to click")
        return
    page = client.get(f"{base}/uitnodiging/{token}", timeout=20)
    if "name=\"password\"" not in page.text:
        print(f"{email}: link does not open the form - {problem_sentence(page.text)}")
        return
    csrf = re.search(r'name="_token"\s+value="([^"]+)"', page.text).group(1)
    response = client.post(
        f"{base}/uitnodiging/{token}",
        data={"_token": csrf, "password": password, "password_confirmation": password},
        timeout=20,
        allow_redirects=False,
    )
    print(f"{email}: accept -> {response.status_code} {response.headers.get('Location')}")
    # Acceptance signs the person in, so the learner page is the proof it worked.
    print(f"{email}: learner page after accepting -> {client.get(base + '/mijn-cursussen', allow_redirects=False).status_code}")


def main() -> None:
    for email, password in PASSWORDS.items():
        activate(email, password)


if __name__ == "__main__":
    main()
