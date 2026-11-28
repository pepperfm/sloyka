"""Local-only HTTP probe; owns and terminates the child PHP server."""
from pathlib import Path
import http.client
import os
import socket
import subprocess
import time

root = Path(__file__).resolve().parent
kernel = root / "http" / "kernel"
env = {"PATH": os.environ["PATH"]}
with socket.socket() as sock:
    sock.bind(("127.0.0.1", 0))
    port = sock.getsockname()[1]

def check(condition, message):
    if not condition:
        raise AssertionError(message)

server = subprocess.Popen(
    ["php", "-d", "display_errors=0", "-S", f"127.0.0.1:{port}",
     str(kernel / "sapi-router.php")],
    cwd=kernel, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
)
try:
    for _ in range(60):
        check(server.poll() is None, "PHP server exited")
        try:
            with socket.create_connection(("127.0.0.1", port), timeout=.2):
                break
        except OSError:
            time.sleep(.05)
    else:
        raise RuntimeError("PHP server did not start")

    cases = [
        ("GET", "/health", 200, "ok", {}, {}),
        ("GET", "/number/42?id=99", 200, "hello:A:42:resolver:hello:99",
         {"X-Fixture-Identity": "A"}, {}),
        ("GET", "/number/7", 200, "hello:B:7:resolver:hello:",
         {"X-Fixture-Identity": "B"}, {}),
        ("GET", "/fails", 500, "Internal Server Error", {}, {}),
        ("GET", "/number/8", 200, "hello:C:8:resolver:hello:",
         {"X-Fixture-Identity": "C"}, {}),
        ("GET", "/absent", 404, "Not Found", {}, {}),
        ("GET", "/tasks", 405, "Method Not Allowed", {}, {"Allow": "POST"}),
        ("POST", "/tasks", 201, "created", {}, {}),
        ("GET", "/hello/A%20B", 200, "A B", {}, {}),
        ("GET", "/number/99999999999999999999999", 400, "Bad Request", {}, {}),
        ("GET", "/health", 400, "Bad Request", {"Host": "evil.test"}, {}),
        ("GET", "/health", 400, "Bad Request", {"Host": "invalid host"}, {}),
    ]
    for method, path, status, body, extra, headers in cases:
        check(server.poll() is None, "PHP server exited")
        conn = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
        try:
            conn.request(method, path, headers={"Host": "fixture.test", **extra})
            res = conn.getresponse()
            actual = res.read().decode()
            check(res.status == status and actual == body, (method, path, res.status, actual))
            check(res.getheader("X-Fixture-Sapi") == "cli-server", "Wrong SAPI")
            for key, value in headers.items():
                check(res.getheader(key) == value, (key, res.getheader(key)))
        finally:
            conn.close()
        print(method, path, status, "PASS")
    # Raw wire read: HTTP client APIs normally hide a HEAD body even if sent.
    with socket.create_connection(("127.0.0.1", port), timeout=3) as sock:
        sock.sendall(b"HEAD /health HTTP/1.0\r\nHost: fixture.test\r\nConnection: close\r\n\r\n")
        chunks = []
        while chunk := sock.recv(8192):
            chunks.append(chunk)
        head, sep, body = b"".join(chunks).partition(b"\r\n\r\n")
        check(bool(sep) and head.splitlines()[0].split()[1] == b"200", head)
        check(b"x-fixture-sapi: cli-server" in head.lower(), head)
        check(body == b"", "HEAD sent a body")
    print("HEAD /health 200 empty wire body PASS")
finally:
    server.terminate()
    try:
        server.wait(timeout=3)
    except subprocess.TimeoutExpired:
        server.kill()
        server.wait(timeout=3)
    check(server.poll() is not None, "PHP child was not stopped")
print("PASS: 13 HTTP requests; owned PHP process stopped")
