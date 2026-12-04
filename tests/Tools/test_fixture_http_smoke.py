"""The fixture HTTP checker talks only to loopback and does not echo secrets."""

import base64
import importlib.util
import json
import sys
import threading
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit


ROOT = Path(__file__).resolve().parents[2]
TOOLS = ROOT / "tools"
sys.path.insert(0, str(TOOLS))
SPEC = importlib.util.spec_from_file_location("fixture_http_smoke", TOOLS / "fixture_http_smoke.py")
if SPEC is None or SPEC.loader is None:
    raise RuntimeError("Could not load fixture HTTP smoke")
SMOKE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(SMOKE)

ADMIN_SECRET = "adminsecretvalue123"
SUBSCRIBER_SECRET = "subscribersecret1234"


class Handler(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def log_message(self, fmt, *args):  # noqa: A003 - BaseHTTPRequestHandler API
        return

    def _send_raw(self, status, body):
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def _send(self, status, payload):
        body = json.dumps(payload).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def _read_body(self):
        length = int(self.headers.get("Content-Length", "0") or "0")
        if length:
            self.rfile.read(length)

    def _auth(self):
        header = self.headers.get("Authorization", "")
        if not header.startswith("Basic "):
            return ""
        try:
            decoded = base64.b64decode(header[6:]).decode("utf-8")
        except (UnicodeError, ValueError):
            return ""
        user, separator, password = decoded.partition(":")
        if separator != ":":
            return ""
        if user == "joowp13_admin" and password == ADMIN_SECRET:
            return "admin"
        if user == "joowp13_subscriber" and password == SUBSCRIBER_SECRET:
            return "subscriber"
        return ""

    def do_GET(self):  # noqa: N802 - BaseHTTPRequestHandler API
        path = urlsplit(self.path).path
        if path == "/wp-json/":
            # WordPress json_encode escapes slashes, so the wire body contains wp\/v2.
            self._send_raw(200, b'{"namespaces":["wp\\/v2"]}')
            return
        if path == "/wp-json/wp/v2/users/me" and self._auth() == "admin":
            self._send(200, {"username": "joowp13_admin", "roles": ["administrator"]})
            return
        if path == "/wp-json/wp/v2/posts/7":
            if getattr(self.server, "deleted", False):
                self._send(404, {"code": "rest_post_invalid_id"})
                return
            self._send(200, {"id": 7, "title": {"rendered": SMOKE.POST_TITLE}})
            return
        self._send(500, {"echo": self.headers.get("Authorization", "")})

    def do_POST(self):  # noqa: N802 - BaseHTTPRequestHandler API
        self._read_body()
        who = self._auth()
        if who == "":
            self._send(401, {"code": "rest_cannot_create", "secret": ADMIN_SECRET})
            return
        if who == "subscriber":
            self._send(403, {"code": "rest_cannot_create"})
            return
        self._send(201, {"id": 7, "title": {"rendered": SMOKE.POST_TITLE}})

    def do_DELETE(self):  # noqa: N802 - BaseHTTPRequestHandler API
        self.server.deleted = True
        self._send(200, {"deleted": True})


class FixtureHttpSmokeTest(unittest.TestCase):
    def test_checker_accepts_the_fixture_contract_and_hides_secrets(self):
        server = ThreadingHTTPServer(("127.0.0.1", 0), Handler)
        port = server.server_address[1]
        thread = threading.Thread(target=server.serve_forever, daemon=True)
        thread.start()
        self.addCleanup(server.server_close)
        self.addCleanup(server.shutdown)
        results = SMOKE.run_checks(f"http://127.0.0.1:{port}", ADMIN_SECRET, SUBSCRIBER_SECRET)
        self.assertEqual(results["anonymous-write"], 401)
        self.assertEqual(results["admin-write"], 201)
        self.assertEqual(results["subscriber-write"], 403)
        self.assertEqual(results["deleted-read"], 404)
        self.assertNotIn(ADMIN_SECRET, json.dumps(results))

    def test_checker_refuses_a_non_loopback_base_url(self):
        with self.assertRaises(ValueError):
            SMOKE.run_checks("http://192.168.10.4", ADMIN_SECRET, SUBSCRIBER_SECRET)

    def test_failure_text_does_not_keep_the_secret(self):
        with self.assertRaises(ValueError) as caught:
            SMOKE.expect(500, 200, "admin-read", f"leak {ADMIN_SECRET}".encode(), [ADMIN_SECRET])
        self.assertNotIn(ADMIN_SECRET, str(caught.exception))


if __name__ == "__main__":
    unittest.main()
