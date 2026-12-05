"""Bounded load and one brute-force measurement, from one address and from ten.

    python3 load.py

Bounds, from the spec and enforced here: 500 requests to /up, 200 sign-in posts, 200
certificate-page reads, 100 API reads. Nothing else is requested, nothing loops, and the
whole script is under a minute.

Two things it does not pretend to do: it cannot present ten *source* addresses on this
machine (the stack answers on loopback, so every request carries the same peer), and it
does not try to exhaust anything. What it can show is what a burst does to the answers
and to a bystander, which is the question a load test is for.
"""
import os
import statistics
import subprocess
import time
from concurrent.futures import ThreadPoolExecutor

import requests

from lib import ANNA, A, Client

BOUNDS = {"up": 500, "login": 200, "certificate": 200, "api": 100}


def mint_token(address: str = ANNA[0]) -> str:
    here = os.path.dirname(os.path.abspath(__file__))
    out = subprocess.run([f"{here}/stack.sh", "exec", "php", "artisan", "vakproef:api-token", address, "--trainee"],
                         capture_output=True, text=True, timeout=180).stdout
    for line in out.splitlines():
        if "|" in line and len(line.strip()) > 30:
            return line.strip()
    return ""


def stamp(times: list[float], statuses: list[int]) -> str:
    ordered = sorted(times)
    at = lambda p: ordered[min(len(ordered) - 1, int(len(ordered) * p))] * 1000  # noqa: E731
    counts = {code: statuses.count(code) for code in sorted(set(statuses))}
    return (f"n={len(statuses)} status={counts} p50={at(0.50):.0f}ms p95={at(0.95):.0f}ms "
            f"max={max(times) * 1000:.0f}ms")


def burst(path: str, count: int, workers: int, method: str = "GET", body: dict | None = None,
          headers: dict | None = None) -> tuple[list[float], list[int]]:
    def one(index: int) -> tuple[float, int]:
        started = time.monotonic()
        try:
            if method == "GET":
                response = requests.get(A + path, headers=headers or {}, timeout=20, allow_redirects=False)
            else:
                response = requests.post(A + path, data=body, headers=headers or {}, timeout=20,
                                         allow_redirects=False)
            return time.monotonic() - started, response.status_code
        except requests.RequestException:
            return time.monotonic() - started, 0

    with ThreadPoolExecutor(max_workers=workers) as pool:
        results = list(pool.map(one, range(count)))
    return [r[0] for r in results], [r[1] for r in results]


def bystander(seconds: float) -> list[int]:
    """A single visitor while the burst runs: does the site still answer, and how fast?"""
    answers, deadline = [], time.monotonic() + seconds
    while time.monotonic() < deadline:
        started = time.monotonic()
        try:
            code = requests.get(A + "/", timeout=20, allow_redirects=False).status_code
        except requests.RequestException:
            code = 0
        answers.append(code)
        time.sleep(max(0.0, 1.0 - (time.monotonic() - started)))
    return answers


def main() -> None:
    print(f"bounds: {BOUNDS}")

    print("== 500 x GET /up, one address, ten at a time, with a visitor alongside")
    with ThreadPoolExecutor(max_workers=1) as pool:
        side = pool.submit(bystander, 12)
        times, statuses = burst("/up", BOUNDS["up"], 10)
        during = side.result()
    print("burst:", stamp(times, statuses))
    print("visitor during the burst:", {code: during.count(code) for code in sorted(set(during))})

    print("== 200 x POST /login, a different unknown address each time (the per-address rule is not the subject)")
    def login_one(index: int) -> tuple[float, int]:
        started = time.monotonic()
        client = Client()
        token = client.page_token("/login")
        response = client.post("/login", {"email": f"burst-{index}@example.com", "password": "x", "_token": token})
        return time.monotonic() - started, response.status_code

    with ThreadPoolExecutor(max_workers=10) as pool:
        results = list(pool.map(login_one, range(BOUNDS["login"])))
    print("sign-in burst:", stamp([r[0] for r in results], [r[1] for r in results]))

    print("== 200 x GET /certificates/<unknown>, one address")
    times, statuses = burst("/certificates/CERT-0000-PW99-ZZZZ", BOUNDS["certificate"], 5)
    print("certificate burst:", stamp(times, statuses))

    token = mint_token()
    print("== 100 x GET /courses/<id> on the API with a learner token"
          if token else "== 100 x GET /courses/<id> on the API without a token (minting failed)")
    headers = {"Accept": "application/json"}
    if token:
        headers["Authorization"] = f"Bearer {token}"
    times, statuses = burst("/courses/00000000-0000-4000-8000-00000000c001", BOUNDS["api"], 5, headers=headers)
    print("api burst:", stamp(times, statuses))

    print("== the same 500 /up requests with ten spoofed client addresses (the app has no trusted proxy)")
    spoof = {"X-Forwarded-For": "203.0.113.7", "X-Real-IP": "203.0.113.7"}
    times, statuses = burst("/up", 100, 10, headers=spoof)
    print("burst:", stamp(times, statuses))
    print("note: X-Forwarded-For is ignored by the app (throttle.py shows the bucket does not move),")
    print("      so a burst from ten addresses cannot be distinguished from one here - the limit that")
    print("      exists is per address+account, and this machine presents one peer.")


if __name__ == "__main__":
    main()
