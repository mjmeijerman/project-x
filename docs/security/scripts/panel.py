"""Read the panel with the cookie jar a real browser left behind.

    python3 panel.py /tmp/pentest-admin.json

Every check here is a GET: the panel's writes are Livewire and are driven by
panel_login.mjs instead, but a page is a page, and whether it echoes an authored
string back as HTML or as text is exactly what a GET shows.
"""
import json
import re
import sys

import requests
from urllib.parse import urlparse

from lib import BASE

PAGES = [
    "/admin",
    "/admin/courses",
    "/admin/trainees",
    "/admin/enrollments",
    "/admin/certificates",
    "/admin/outbox",
    "/admin/appearance",
    "/admin/beheerders",
    "/admin/features",
    "/admin/translations",
]


def session_from(storage_state: str) -> requests.Session:
    state = json.load(open(storage_state))
    http = requests.Session()
    for cookie in state["cookies"]:
        # The browser ran inside the compose network (host `nginx`); this script runs
        # wherever the report's reader runs it, so the cookie is re-homed on the host
        # in BASE and nothing else about it changes.
        http.cookies.set(cookie["name"], cookie["value"], domain=urlparse(BASE).hostname, path=cookie["path"])
    return http


def main(storage_state: str) -> None:
    http = session_from(storage_state)
    for page in PAGES:
        response = http.get(BASE + page, timeout=20, allow_redirects=False)
        print(f"{response.status_code} {page}")

    # Stored-XSS probe: the course the API created with a script tag in its title
    # (docs/security/README.md, finding F-?). If the panel prints it as text, the
    # page contains the escaped form and never a live tag.
    listing = http.get(BASE + "/admin/courses", timeout=20)
    print("escaped title present:", "&lt;img" in listing.text)
    print("live img tag present:", bool(re.search(r"<img\s+src=x", listing.text)))


if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else "/tmp/pentest-admin.json")
