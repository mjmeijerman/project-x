"""Every HTTP method, the header ceiling, a bounded slow request, and the error pages.

    python3 http.py

Nothing here writes anything or holds a connection longer than fifteen seconds: the
oversized header is one request, the slow one is one connection, and the methods are one
each. The question is what the edge says, not whether it can be broken today.
"""
import socket
import time
from urllib.parse import urlparse

import requests

from lib import A, Client

HOST = urlparse(A).hostname
PORT = urlparse(A).port or 80


def raw(request: str, read_seconds: float = 5.0) -> str:
    with socket.create_connection((HOST, PORT), timeout=10) as sock:
        sock.sendall(request.encode())
        sock.settimeout(read_seconds)
        chunks = []
        try:
            while True:
                data = sock.recv(65536)
                if not data:
                    break
                chunks.append(data)
        except socket.timeout:
            pass
    return b"".join(chunks).decode("latin-1")


def headline(text: str) -> str:
    first = text.split("\r\n")[0] or "(no answer within the read window)"
    return first


def main() -> None:
    print("== every method on three routes")
    for path in ("/up", "/login", "/certificates/CERT-9999-PW99-BCD2"):
        row = {}
        for method in ("GET", "HEAD", "POST", "PUT", "PATCH", "DELETE", "OPTIONS", "TRACE"):
            response = requests.request(method, A + path, timeout=20, allow_redirects=False)
            row[method] = response.status_code
            if method == "OPTIONS":
                row["OPTIONS allow"] = response.headers.get("Allow", "-")
        print(f"{path}: {row}")

    print("== a method override header on a route that only takes POST")
    client = Client()
    token = client.page_token("/login")
    response = client.http.post(A + "/login", data={"_token": token, "email": "anna@example.com", "password": "x"},
                                headers={"X-HTTP-Method-Override": "GET"}, allow_redirects=False, timeout=20)
    print("POST /login with X-HTTP-Method-Override: GET ->", response.status_code)

    print("== header ceiling: 8k, 32k, 64k in one header")
    for size in (8192, 32768, 65536):
        request = (f"GET /up HTTP/1.1\r\nHost: 127.0.0.1\r\nX-Pentest: {'a' * size}\r\n"
                   "Connection: close\r\n\r\n")
        print(f"{size:>6} bytes: {headline(raw(request))}")

    print("== a slow request: headers trickled, then a fifteen second silence")
    started = time.monotonic()
    with socket.create_connection((HOST, PORT), timeout=20) as sock:
        sock.sendall(b"GET /up HTTP/1.1\r\nHost: 127.0.0.1\r\n")
        time.sleep(1)
        sock.sendall(b"X-Pentest: slow\r\n")
        time.sleep(15)
        sock.sendall(b"\r\n")
        sock.settimeout(10)
        try:
            answer = sock.recv(4096).decode("latin-1").split("\r\n")[0]
        except socket.timeout:
            answer = "(no answer; the connection was still open after the silence)"
    print(f"trickled for {time.monotonic() - started:.0f}s -> {answer}")

    print("== the error pages, and what they say about the server")
    for path in ("/does-not-exist", "/.env", "/admin", "/certificates/CERT-9999-PW99-BCD2"):
        response = requests.get(A + path, timeout=20, allow_redirects=False)
        body = response.text.lower()
        marks = [name for name, needle in (("stack", "stack trace"), ("sql", "sqlstate"),
                                           ("laravel path", "/var/www"), ("php", "php warning")) if needle in body]
        print(f"{path}: {response.status_code} server={response.headers.get('Server', '-')} "
              f"bytes={len(response.content)} leaks={marks or '-'}")

    print("== 419 and 429 pages by hand")
    response = requests.post(A + "/login", data={"email": "x", "password": "y"}, timeout=20, allow_redirects=False)
    print("POST /login without a token:", response.status_code, "leaks=",
          [name for name, needle in (("stack", "stack trace"), ("laravel path", "/var/www"))
           if needle in response.text.lower()] or "-")
    for _ in range(31):
        last = requests.get(A + "/certificates/CERT-9999-PW99-BCD2", timeout=20, allow_redirects=False)
    print("the 31st certificate read:", last.status_code, "Retry-After:", last.headers.get("Retry-After", "-"),
          "body bytes:", len(last.content))


if __name__ == "__main__":
    main()
