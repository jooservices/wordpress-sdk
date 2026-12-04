"""Fixture HTTP checks against the disposable WordPress site.

These requests use the seeded application passwords directly. They prove the
fixture, not the SDK. JOOWP-9 and JOOWP-10 still own SDK network and auth.
"""

from __future__ import annotations

import json
import os
import sys
import urllib.error
import urllib.request
from urllib.parse import urlsplit

from fixture_policy import REQUIRED_USERS, assert_site_url, redact

POST_TITLE = "JOOWP-13 disposable smoke"
POST_BODY = "Disposable fixture smoke."
USER_AGENT = "joowp13-fixture-smoke"


class LoopbackRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):  # type: ignore[no-untyped-def]
        parts = urlsplit(newurl)
        if parts.scheme != "http" or parts.hostname != "127.0.0.1":
            raise ValueError("refusing redirect off loopback")
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def request(
    opener: urllib.request.OpenerDirector,
    base_url: str,
    path: str,
    method: str,
    payload: dict[str, str] | None,
    user: str | None,
    password: str | None,
    secrets: list[str],
) -> tuple[int, bytes]:
    url = base_url + path
    origin = urlsplit(base_url)
    target = urlsplit(url)
    if target.scheme != "http" or target.hostname != "127.0.0.1" or target.port != origin.port:
        raise ValueError("fixture request left the loopback origin")
    headers = {"User-Agent": USER_AGENT, "Accept": "application/json"}
    data = None
    if payload is not None:
        data = json.dumps(payload).encode("utf-8")
        headers["Content-Type"] = "application/json"
    if user is not None and password is not None:
        import base64

        token = base64.b64encode(f"{user}:{''.join(password.split())}".encode("utf-8")).decode("ascii")
        headers["Authorization"] = f"Basic {token}"
    try:
        with opener.open(urllib.request.Request(url, data=data, headers=headers, method=method), timeout=30) as response:
            return response.status, response.read(1_000_000)
    except urllib.error.HTTPError as error:
        try:
            return error.code, error.read(1_000_000)
        finally:
            error.close()
    except ValueError:
        raise
    except Exception as exc:
        raise ValueError("fixture HTTP request failed: " + redact(str(exc), secrets)) from None


def expect(status: int, wanted: int, label: str, body: bytes, secrets: list[str]) -> None:
    if status != wanted:
        detail = redact(body[:180].decode("utf-8", "replace"), secrets)
        raise ValueError(f"{label} returned {status}, expected {wanted}: {detail}")


def run_checks(base_url: str, admin_password: str, subscriber_password: str) -> dict[str, int]:
    base_url = assert_site_url(base_url)
    secrets = [admin_password, subscriber_password, "".join(admin_password.split()), "".join(subscriber_password.split())]
    opener = urllib.request.build_opener(LoopbackRedirect)
    admin = "joowp13_admin"
    subscriber = "joowp13_subscriber"
    results: dict[str, int] = {}

    status, body = request(opener, base_url, "/wp-json/", "GET", None, None, None, secrets)
    expect(status, 200, "public-index", body, secrets)
    namespaces = json.loads(body.decode("utf-8")).get("namespaces")
    if not isinstance(namespaces, list) or "wp/v2" not in namespaces:
        raise ValueError("public REST index did not advertise wp/v2")
    results["public-index"] = status

    status, body = request(opener, base_url, "/wp-json/wp/v2/posts", "POST", {"title": POST_TITLE}, None, None, secrets)
    expect(status, 401, "anonymous-write", body, secrets)
    results["anonymous-write"] = status

    status, body = request(
        opener,
        base_url,
        "/wp-json/wp/v2/users/me?context=edit",
        "GET",
        None,
        admin,
        admin_password,
        secrets,
    )
    expect(status, 200, "admin-read", body, secrets)
    identity = json.loads(body.decode("utf-8"))
    roles = identity.get("roles") if isinstance(identity, dict) else None
    if not isinstance(identity, dict) or identity.get("username") != admin or not isinstance(roles, list) or "administrator" not in roles:
        visible = sorted(identity) if isinstance(identity, dict) else []
        raise ValueError("admin read did not return the seeded administrator: keys=" + ",".join(visible))
    results["admin-read"] = status

    post_id = None
    try:
        status, body = request(
            opener,
            base_url,
            "/wp-json/wp/v2/posts",
            "POST",
            {"title": POST_TITLE, "content": POST_BODY, "status": "publish"},
            admin,
            admin_password,
            secrets,
        )
        expect(status, 201, "admin-write", body, secrets)
        created = json.loads(body.decode("utf-8"))
        post_id = created.get("id")
        rendered = ((created.get("title") or {}).get("rendered"))
        if not isinstance(post_id, int) or rendered != POST_TITLE:
            raise ValueError("admin write did not return the fixture post")
        results["admin-write"] = status

        status, body = request(opener, base_url, f"/wp-json/wp/v2/posts/{post_id}", "GET", None, None, None, secrets)
        expect(status, 200, "public-read", body, secrets)
        if json.loads(body.decode("utf-8")).get("title", {}).get("rendered") != POST_TITLE:
            raise ValueError("public read did not return the fixture post")
        results["public-read"] = status

        status, body = request(
            opener,
            base_url,
            "/wp-json/wp/v2/posts",
            "POST",
            {"title": POST_TITLE, "status": "publish"},
            subscriber,
            subscriber_password,
            secrets,
        )
        expect(status, 403, "subscriber-write", body, secrets)
        results["subscriber-write"] = status
    finally:
        if isinstance(post_id, int):
            status, body = request(
                opener,
                base_url,
                f"/wp-json/wp/v2/posts/{post_id}?force=true",
                "DELETE",
                None,
                admin,
                admin_password,
                secrets,
            )
            expect(status, 200, "delete", body, secrets)
            results["delete"] = status
            status, body = request(opener, base_url, f"/wp-json/wp/v2/posts/{post_id}", "GET", None, None, None, secrets)
            expect(status, 404, "deleted-read", body, secrets)
            results["deleted-read"] = status

    if subscriber not in REQUIRED_USERS:
        raise ValueError("subscriber fixture user is not in the seed catalog")
    return results


def main() -> int:
    base_url = os.environ.get("WP_FIXTURE_SITE_URL", "")
    admin_password = os.environ.get("WP_FIXTURE_ADMIN_APP_PASSWORD", "")
    subscriber_password = os.environ.get("WP_FIXTURE_SUBSCRIBER_APP_PASSWORD", "")
    if not admin_password or not subscriber_password:
        print("fixture-http: missing fixture application password", file=sys.stderr)
        return 2
    try:
        results = run_checks(base_url, admin_password, subscriber_password)
    except (ValueError, json.JSONDecodeError) as exc:
        print("fixture-http: " + redact(str(exc), [admin_password, subscriber_password]), file=sys.stderr)
        return 1
    for name, status in results.items():
        print(f"disposable-wordpress: fixture-{name}={status}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
