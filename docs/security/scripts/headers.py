"""Transport and headers, as an outsider sees them.

    python3 headers.py

The stack runs behind no TLS here, so the HTTPS question is asked the way a proxy asks
it: `X-Forwarded-Proto: https` on a plain request. What Laravel does with that header is
the difference between a cookie marked Secure in production and one that is not.
"""
import re

import requests

from lib import BASE

HTML_PAGES = ["/", "/login", "/admin/login", "/wachtwoord-vergeten", "/twee-factor/instellen"]


def main() -> None:
    print("== headers on an HTML page")
    for path in HTML_PAGES:
        response = requests.get(BASE + path, timeout=20, allow_redirects=False)
        interesting = {
            key: value
            for key, value in response.headers.items()
            if key.lower() in {"content-security-policy", "strict-transport-security", "permissions-policy",
                               "x-frame-options", "x-content-type-options", "referrer-policy", "server"}
        }
        print(f"{response.status_code} {path}: {interesting}")

    print("== the session cookie, plain and behind a TLS-terminating proxy")
    for label, headers in (("plain", {}), ("proxy says https", {"X-Forwarded-Proto": "https"})):
        response = requests.get(BASE + "/login", headers=headers, timeout=20)
        cookie = response.headers.get("Set-Cookie", "")
        cookie = re.sub(r"(laravel-session|XSRF-TOKEN)=[^;]+", r"\1=<value>", cookie)
        print(f"{label}: {cookie}")

    print("== a brand file the panel would accept from an admin (SVG with a script)")
    response = requests.get(BASE + "/brand/demo/favicon.svg", timeout=20)
    print(response.status_code, response.headers.get("Content-Type"))
    print("csp:", response.headers.get("Content-Security-Policy"))
    print("nosniff:", response.headers.get("X-Content-Type-Options"))
    php_as_png = requests.get(BASE + "/brand/demo/logo-96.png", timeout=20)
    print("a php file named .png:", php_as_png.status_code, php_as_png.headers.get("Content-Type"))

    print("== what is not served")
    for path in ("/.env", "/.git/config", "/storage/logs/laravel.log", "/vendor/autoload.php",
                 "/horizon", "/horizon/api/stats", "/up"):
        response = requests.get(BASE + path, timeout=20, allow_redirects=False)
        print(f"{response.status_code} {path}")


if __name__ == "__main__":
    main()
