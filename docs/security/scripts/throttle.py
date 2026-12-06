"""Throttle bypass: five ways to ask the same question without being counted.

    python3 throttle.py

The certificate page is the one route whose budget is per address (`throttle:30,1`), so it
is the honest target: 35 requests say where the wall is, and then each of the five tricks
is tried to get past it. The learner login is asked the other question - is there a bucket
per *IP* at all (PW-06), and does one person's lockout reach another person's account.

Everything here is bounded: no loop runs more than 35 requests and the whole script is
under 200.
"""
import time

import requests

from lib import A, ANNA, TLS, Client


CERT = "CERT-9999-PW99-BCD2"


def ask(path: str, headers: dict | None = None, method: str = "GET") -> int:
    return requests.request(method, A + path, headers=headers or {}, timeout=20, allow_redirects=False).status_code


def certificate_wall() -> None:
    print("== the certificate page: 35 unknown references, one address")
    codes = [ask(f"/certificates/{CERT}") for _ in range(35)]
    print("answers:", "".join("4" if c == 404 else "2" if c == 429 else "?" for c in codes))
    print("404s:", codes.count(404), "429s:", codes.count(429))

    print("== the same wall, with a different X-Forwarded-For on every request")
    codes = [ask(f"/certificates/{CERT}", {"X-Forwarded-For": f"203.0.113.{n}"}) for n in range(12)]
    print("answers:", codes)

    print("== the same wall, with X-Real-IP and Forwarded-For both forged")
    codes = [ask(f"/certificates/{CERT}", {"X-Real-IP": f"198.51.100.{n}", "Forwarded": f"for=198.51.100.{n}"})
             for n in range(6)]
    print("answers:", codes)

    print("== case, trailing slash and a doubled slash: three spellings, one bucket?")
    for path in (f"/certificates/{CERT}/", f"/Certificates/{CERT}", f"//certificates/{CERT}", f"/certificates/{CERT}?x=1"):
        print(path, "->", ask(path))

    print("== HEAD and POST on the same route")
    print("HEAD ->", ask(f"/certificates/{CERT}", method="HEAD"), "POST ->", ask(f"/certificates/{CERT}", method="POST"))


def read_back(client: Client) -> str:
    """What the person actually reads: the sentence after the redirect, not the status."""
    body = client.get("/login").text
    for sentence in ("Te veel pogingen", "klopt niet"):
        if sentence in body:
            return sentence
    return "neither sentence"


def drain(email: str = ANNA[0], tries: int = 8) -> None:
    """Wait until the login bucket for this address is empty.

    The limiter's decay is sixty seconds and it survives a script that was run a minute
    ago, so a harness that does not wait reads its own previous run as "throttled from
    the first attempt". Bounded: eight ten-second waits, then it says so and goes on.
    """
    for _ in range(tries):
        client = Client()
        client.post("/login", {"email": email, "password": "drain-probe"})
        if read_back(client) == "klopt niet":
            return
        time.sleep(10)
    print("login bucket did not drain; the numbers below start from a full bucket")


def login_buckets() -> None:
    drain()
    print("== the learner login: seven wrong passwords, one address (the documented rule)")
    client = Client()
    answers = []
    for attempt in range(7):
        response = client.post("/login", {"email": ANNA[0], "password": f"nope-{attempt}"})
        answers.append((response.status_code, read_back(client)))
    print("answers:", answers)

    print("== the correct password while that bucket is full: is the learner locked out?")
    locked = Client()
    response = locked.post("/login", {"email": ANNA[0], "password": ANNA[1]})
    print("honest login from the same address:", response.status_code, read_back(locked))

    print("== the same client, a second address: is there a per-IP bucket? (PW-06)")
    # Ten accounts, five guesses each: the sweep a password-spraying run would do, cut
    # down to a size that measures the rule rather than the network.
    sweep = []
    for n in range(1, 11):
        client = Client()
        for attempt in range(5):
            response = client.post("/login", {"email": f"target{n}@example.com", "password": f"guess-{attempt}"})
        sweep.append(response.status_code)
    print("last answer per account:", sweep)
    print("accounts still answering normally:", sweep.count(302))

    print("== another account from the same address, while anna's bucket is full")
    other = Client()
    response = other.post("/login", {"email": "bram@example.com", "password": "wrong"})
    print("bram, wrong password:", response.status_code, read_back(other))

    print("== a stranger's five guesses: does the learner's own login survive? (PW-06)")
    # The finding's second half was "a stranger can lock a named learner out of her own
    # training". Both of the controller's budgets are keyed on the caller's ip (the
    # account one on address *and* ip), so the answer depends on which ip the honest
    # login arrives from - and a source address cannot be chosen on a loopback connect,
    # because docker publishes the port: every request from this machine arrives as the
    # bridge gateway. Two doors do reach instance A under two different ips: the
    # published port (the gateway) and the TLS proxy in front of it (the proxy's own
    # address). Same Redis, same account, two buckets.

    def anna_via_proxy():
        client = Client(TLS, verify=False)
        response = client.post("/login", {"email": ANNA[0], "password": ANNA[1]})
        return response.status_code, response.headers.get("Location", "")

    print("anna through the proxy, before the spray:", anna_via_proxy())

    stranger = Client()
    for attempt in range(5):
        stranger.post("/login", {"email": ANNA[0], "password": f"stranger-{attempt}"})
    print("stranger on the published port, five wrong guesses: 302", read_back(stranger))

    print("anna through the proxy, after the spray:", anna_via_proxy())

    locked = stranger.post("/login", {"email": ANNA[0], "password": ANNA[1]})
    print("anna on the published port, after the spray:", locked.status_code, read_back(stranger))

    print("== a second cookie jar on the same address and the same account")
    jar_one = Client()
    jar_one.post("/login", {"email": ANNA[0], "password": "wrong"})
    jar_two = requests.Session()
    page = jar_two.get(A + "/login", timeout=20)
    import re

    token = re.search(r'name="_token"\s+value="([^"]+)"', page.text).group(1)
    response = jar_two.post(A + "/login", data={"_token": token, "email": ANNA[0], "password": "wrong"},
                            allow_redirects=False, timeout=20)
    print("fresh jar, same address, wrong password:", response.status_code)


if __name__ == "__main__":
    certificate_wall()
    login_buckets()
