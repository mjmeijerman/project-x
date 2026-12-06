"""Transport and headers, as an outsider sees them - plain, and behind a TLS proxy.

    python3 headers.py

Three questions, three answers:

1. What headers does a page carry in the instance's own voice (no proxy in front)?
2. Behind a proxy that terminates TLS and says so (`X-Forwarded-Proto: https`), is the
   session cookie marked `Secure`? Does anything send `Strict-Transport-Security`? Does a
   redirect keep the scheme the visitor used, or downgrade them?
3. Does the HTML reference anything over `http://` when it is served over `https://`
   (a mixed-content sweep a browser would otherwise do by refusing to load it)?

The proxy in front is `tls/nginx.conf`, which is the customer's half of the answer: it
adds no HSTS of its own, because the report has to state what the *application* ships.
"""
import re

import requests

from lib import A, TLS

HTML_PAGES = ["/", "/login", "/admin/login", "/wachtwoord-vergeten", "/twee-factor/instellen"]
WATCHED = {"content-security-policy", "strict-transport-security", "permissions-policy", "x-frame-options",
           "x-content-type-options", "referrer-policy", "server", "location"}


def scrub(cookie: str) -> str:
    """The cookie's flags without the cookie: what a reader needs to judge it."""
    return re.sub(r"^(XSRF-TOKEN|laravel-session|laravel_session)=[^;]+", r"\1=<value>", cookie.strip())


def plain() -> None:
    print("== headers on an HTML page, no proxy")
    for path in HTML_PAGES:
        response = requests.get(A + path, timeout=20, allow_redirects=False)
        interesting = {
            key: value for key, value in response.headers.items() if key.lower() in WATCHED
        }
        print(f"{response.status_code} {path}: {interesting}")

    print("== the session cookie, asked two ways")
    for label, base in (("plain http", A), ("proxy says https", TLS)):
        response = requests.get(base + "/login", timeout=20, verify=False)
        for cookie in response.raw.headers.getlist("Set-Cookie"):
            print(f"{label}: {scrub(cookie)}")

    print("== the brand files this instance serves (uploads.py puts them there)")
    for name in ("favicon.svg", "logo-96.png", "favicon-32.png"):
        response = requests.get(f"{A}/brand/vakproef1/{name}", timeout=20)
        print(f"{response.status_code} /brand/vakproef1/{name} {response.headers.get('Content-Type')}",
              "csp:", response.headers.get("Content-Security-Policy"),
              "nosniff:", response.headers.get("X-Content-Type-Options"))

    print("== what is not served")
    for path in ("/.env", "/.git/config", "/storage/logs/laravel.log", "/vendor/autoload.php",
                 "/horizon", "/horizon/api/stats", "/up"):
        response = requests.get(A + path, timeout=20, allow_redirects=False)
        print(f"{response.status_code} {path}")


def tls() -> None:
    print("== behind the TLS proxy (tls/nginx.conf, self-signed)")
    login = requests.get(TLS + "/login", timeout=20, verify=False)
    print("HSTS on /login:", login.headers.get("Strict-Transport-Security", "ABSENT"))
    for cookie in login.raw.headers.getlist("Set-Cookie"):
        print("cookie:", scrub(cookie))
        print("  Secure:", "secure" in cookie.lower())

    # A page behind the auth wall redirects; the scheme in that Location is what a
    # browser follows, so a downgrade here hands the cookie to plain http.
    protected = requests.get(TLS + "/mijn-cursussen", timeout=20, allow_redirects=False, verify=False)
    print("protected page:", protected.status_code, "Location:", protected.headers.get("Location"))

    # X-Forwarded-Proto is the header a proxy uses to say "the visitor used https".
    # Laravel only reads it from a trusted proxy; asking directly is the same question
    # with the proxy removed.
    for header in ({}, {"X-Forwarded-Proto": "https"}):
        response = requests.get(A + "/login", headers=header, timeout=20, allow_redirects=False)
        cookies = [scrub(c) for c in response.raw.headers.getlist("Set-Cookie")]
        print(f"plain request, headers={header or 'none'} -> any Secure: "
              f"{any('secure' in c.lower() for c in cookies)}")

    print("== mixed content: http:// references in a page served over https")
    page = requests.get(TLS + "/", timeout=20, verify=False).text
    references = sorted(set(re.findall(r'(?:src|href|action)="(http://[^"]+)"', page)))
    print("http:// references:", references or "none")
    print("byte count:", len(page))

    print("== what a stranger learns from the proxy's error page (no app behind it)")
    print("plaintext http on the TLS port:",
          requests.get(TLS.replace("https://", "http://") + "/", timeout=20).status_code)


def main() -> None:
    plain()
    tls()


if __name__ == "__main__":
    main()
