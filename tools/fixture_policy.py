"""Rules for the disposable WordPress fixture.

The orchestrator calls this module so project names, loopback URLs and the
supported WordPress versions stay in one place. It refuses names that would
select existing joowp-sdk Compose projects and refuses any host other than
127.0.0.1.
"""

from __future__ import annotations

import csv
import io
import os
import re
import shlex
import socket
import sys
from pathlib import Path

LATEST_VERSION = "7.1.5"
PORT_MIN = 1024
PORT_MAX = 65535
PROJECT_RE = re.compile(r"^joowp13(?:-[a-z0-9]{1,20}){0,3}$")
ENV_KEY_RE = re.compile(r"^WP_FIXTURE_[A-Z0-9_]+$")
SECRET_RE = re.compile(r"^[A-Za-z0-9]{16,128}$")
CONSUMER_IMAGE_RE = re.compile(r"^[a-z0-9][a-z0-9._:/-]{0,120}$")

# Checksums verified against the files wordpress.org published for these releases.
VERSIONS: dict[str, dict[str, str]] = {
    "7.1.5": {
        "sha256": "053857d980eaee8702c617c685948becb9be2523ba0dcbc98e4dbb2300367c79",
        "sha1": "f79cd80a8f8152edd88ef9be859ae765f2ec6c36",
        "image": "wordpress:7.1.5-php8.5-apache",
        "source": "official",
    },
    "7.0.9": {
        "sha256": "786bf2fc7b2dfa0e2cc5d7833b1e360bfec304d56bae841626b5bb9863e5ac8c",
        "sha1": "c4a877ac1fe1c831d98516854ad17909388581b4",
        "image": "joowp13-wordpress:7.0.9-php8.5",
        "source": "tarball",
    },
    "6.9.12": {
        "sha256": "9a3c0b04cb05186f6b2cad955bd6b0d709ea21985476c8ace425ffd336fcb513",
        "sha1": "5498af0d9e2fa55351602f28c50b8d2507640ac8",
        "image": "joowp13-wordpress:6.9.12-php8.5",
        "source": "tarball",
    },
}

REQUIRED_USERS: dict[str, dict[str, str]] = {
    "joowp13_admin": {"role": "administrator", "email": "joowp13-admin@example.invalid"},
    "joowp13_editor": {"role": "editor", "email": "joowp13-editor@example.invalid"},
    "joowp13_author": {"role": "author", "email": "joowp13-author@example.invalid"},
    "joowp13_subscriber": {"role": "subscriber", "email": "joowp13-subscriber@example.invalid"},
    "joowp13_reviewer": {"role": "joowp13_reviewer", "email": "joowp13-reviewer@example.invalid"},
}

REQUIRED_ROLES = frozenset(
    {"administrator", "editor", "author", "contributor", "subscriber", "joowp13_reviewer"}
)


def assert_project(name: str) -> str:
    if "joowp-sdk" in name or not PROJECT_RE.fullmatch(name):
        raise ValueError("invalid fixture project name")
    return name


def assert_version(version: str) -> str:
    if version not in VERSIONS:
        raise ValueError("unsupported WordPress fixture version")
    return version


def assert_wordpress_image(image: str, version: str | None = None) -> str:
    allowed = {item["image"] for item in VERSIONS.values()}
    if image not in allowed or image.startswith("joowp-sdk"):
        raise ValueError("unsupported WordPress fixture image")
    if version is not None and image != VERSIONS[assert_version(version)]["image"]:
        raise ValueError("WordPress image does not match the fixture version")
    return image


def assert_consumer_image(image: str) -> str:
    if image.startswith("joowp-sdk") or not CONSUMER_IMAGE_RE.fullmatch(image):
        raise ValueError("unsupported package-consumer image")
    return image


def assert_site_url(url: str) -> str:
    from urllib.parse import urlsplit

    parts = urlsplit(url.strip())
    if parts.username or parts.password or parts.query or parts.fragment:
        raise ValueError("fixture URL must be http://127.0.0.1:<port>")
    if parts.scheme != "http" or parts.hostname != "127.0.0.1":
        raise ValueError("fixture URL must be http://127.0.0.1:<port>")
    port = parts.port
    if port is None:
        raise ValueError("fixture URL must be http://127.0.0.1:<port>")
    assert_port(port)
    path = parts.path.rstrip("/")
    if path not in ("",):
        raise ValueError("fixture URL must be http://127.0.0.1:<port>")
    return f"http://127.0.0.1:{port}"


def assert_port(port: int | str) -> int:
    try:
        number = int(port)
    except (TypeError, ValueError) as exc:
        raise ValueError("invalid fixture port") from exc
    if number < PORT_MIN or number > PORT_MAX:
        raise ValueError("invalid fixture port")
    return number


def port_is_free(port: int) -> bool:
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as sock:
        try:
            sock.bind(("127.0.0.1", port))
        except OSError:
            return False
    return True


def pick_port(start: int, end: int) -> int:
    first = assert_port(start)
    last = assert_port(end)
    if first > last:
        raise ValueError("invalid fixture port range")
    for port in range(first, last + 1):
        if port_is_free(port):
            return port
    raise ValueError("no free loopback port in the fixture range")


def image_for(version: str) -> str:
    return VERSIONS[assert_version(version)]["image"]


def checksum(version: str, kind: str) -> str:
    if kind not in ("sha256", "sha1"):
        raise ValueError("unknown checksum kind")
    return VERSIONS[assert_version(version)][kind]


def needs_tarball(version: str) -> bool:
    return VERSIONS[assert_version(version)]["source"] == "tarball"


def write_env(path: str, project: str, port: int, version: str, image: str) -> None:
    from secrets import token_hex

    normalized = assert_site_url(f"http://127.0.0.1:{assert_port(port)}")
    values = {
        "WP_FIXTURE_PROJECT": assert_project(project),
        "WP_FIXTURE_PORT": str(assert_port(port)),
        "WP_FIXTURE_VERSION": assert_version(version),
        "WP_FIXTURE_WORDPRESS_IMAGE": assert_wordpress_image(image, version),
        "WP_FIXTURE_SITE_URL": normalized,
        "WP_FIXTURE_DB_PASSWORD": token_hex(24),
        "WP_FIXTURE_DB_ROOT_PASSWORD": token_hex(24),
        "WP_FIXTURE_ADMIN_PASSWORD": token_hex(24),
        "WP_FIXTURE_EDITOR_PASSWORD": token_hex(24),
        "WP_FIXTURE_AUTHOR_PASSWORD": token_hex(24),
        "WP_FIXTURE_SUBSCRIBER_PASSWORD": token_hex(24),
        "WP_FIXTURE_REVIEWER_PASSWORD": token_hex(24),
    }
    target = Path(path)
    target.parent.mkdir(parents=True, exist_ok=True)
    temporary = target.with_suffix(target.suffix + ".tmp")
    temporary.write_text(render_env(values), encoding="utf-8")
    temporary.chmod(0o600)
    temporary.replace(target)
    target.chmod(0o600)


def render_env(values: dict[str, str]) -> str:
    lines = [f"{assert_env_key(key)}={shlex.quote(value)}" for key, value in values.items()]
    return "\n".join(lines) + "\n"


def assert_env_key(key: str) -> str:
    if not ENV_KEY_RE.fullmatch(key):
        raise ValueError("invalid fixture env name")
    return key


def normalize_secret(value: str) -> str:
    compact = "".join(value.split())
    if not SECRET_RE.fullmatch(compact):
        raise ValueError("refusing to store a malformed fixture secret")
    return compact


def append_env(path: str, key: str, value: str) -> None:
    secret = normalize_secret(value)
    line = f"{assert_env_key(key)}={shlex.quote(secret)}\n"
    target = Path(path)
    if not target.is_file():
        raise ValueError("fixture env file is missing")
    with target.open("a", encoding="utf-8") as handle:
        handle.write(line)
    target.chmod(0o600)


def assert_roster(csv_text: str) -> None:
    reader = csv.DictReader(io.StringIO(csv_text.replace("\r\n", "\n").replace("\r", "\n")))
    found: dict[str, str] = {}
    for row in reader:
        login = (row.get("user_login") or "").strip()
        roles = (row.get("roles") or "").strip()
        if login:
            found[login] = roles
    missing = [login for login, spec in REQUIRED_USERS.items() if found.get(login) != spec["role"]]
    if missing:
        raise ValueError("seeded users missing or mismatched: " + ", ".join(sorted(missing)))


def assert_roles(text: str) -> None:
    found = {line.strip() for line in text.replace("\r", "").splitlines() if line.strip() and line.strip() != "role"}
    missing = REQUIRED_ROLES - found
    if missing:
        raise ValueError("seeded roles missing: " + ", ".join(sorted(missing)))


def split_seed_report(text: str) -> tuple[str, str]:
    normalized = text.replace("\r\n", "\n").replace("\r", "\n")
    marker = "\n---roles---\n"
    if marker not in f"\n{normalized}\n" and not normalized.startswith("---roles---\n"):
        if "---roles---" not in normalized:
            raise ValueError("seed report has no role section")
    parts = normalized.split("---roles---", 1)
    if len(parts) != 2:
        raise ValueError("seed report has no role section")
    return parts[0].strip() + "\n", parts[1].strip() + "\n"


def assert_seed_report(text: str) -> None:
    users, roles = split_seed_report(text)
    assert_roster(users)
    assert_roles(roles)


def secret_values() -> list[str]:
    found: list[str] = []
    for key, value in os.environ.items():
        if key.startswith("WP_FIXTURE_") and "PASSWORD" in key and value:
            found.append(value)
            compact = "".join(value.split())
            if compact != value:
                found.append(compact)
    return found


def redact(text: str, secrets: list[str] | None = None) -> str:
    redacted = text
    for secret in secrets if secrets is not None else secret_values():
        if len(secret) >= 8:
            redacted = redacted.replace(secret, "***")
    return redacted


def main(argv: list[str]) -> int:
    try:
        return dispatch(argv)
    except ValueError as exc:
        print(f"fixture-policy: {exc}", file=sys.stderr)
        return 2


def dispatch(argv: list[str]) -> int:
    if len(argv) < 2:
        raise ValueError("missing command")
    command = argv[1]
    if command == "latest-version":
        print(LATEST_VERSION)
    elif command == "check-project" and len(argv) == 3:
        print(assert_project(argv[2]))
    elif command == "check-url" and len(argv) == 3:
        print(assert_site_url(argv[2]))
    elif command == "check-version" and len(argv) == 3:
        print(assert_version(argv[2]))
    elif command == "check-port" and len(argv) == 3:
        number = assert_port(argv[2])
        if not port_is_free(number):
            raise ValueError("fixture port is already in use")
        print(number)
    elif command == "pick-port" and len(argv) == 4:
        print(pick_port(assert_port(argv[2]), assert_port(argv[3])))
    elif command == "image" and len(argv) == 3:
        print(image_for(argv[2]))
    elif command == "checksum" and len(argv) == 4:
        print(checksum(argv[2], argv[3]))
    elif command == "needs-tarball" and len(argv) == 3:
        print("yes" if needs_tarball(argv[2]) else "no")
    elif command == "check-image" and len(argv) == 3:
        print(assert_wordpress_image(argv[2]))
    elif command == "check-consumer-image" and len(argv) == 3:
        print(assert_consumer_image(argv[2]))
    elif command == "append-env" and len(argv) == 4:
        append_env(argv[2], argv[3], sys.stdin.read())
    elif command == "check-seed":
        assert_seed_report(sys.stdin.read())
    elif command == "redact":
        sys.stdout.write(redact(sys.stdin.read()))
    else:
        raise ValueError("unknown fixture policy command")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
