"""Safety checks for the disposable WordPress fixture policy."""

import importlib.util
import os
import stat
import subprocess
import tempfile
import unittest
from pathlib import Path


ROOT = Path(__file__).resolve().parents[2]
POLICY_PATH = ROOT / "tools" / "fixture_policy.py"
SPEC = importlib.util.spec_from_file_location("fixture_policy", POLICY_PATH)
if SPEC is None or SPEC.loader is None:
    raise RuntimeError("Could not load fixture policy")
POLICY = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(POLICY)


class FixturePolicyTest(unittest.TestCase):
    def test_latest_version_is_the_reviewed_stable_release(self):
        self.assertEqual(POLICY.LATEST_VERSION, "7.1.5")
        self.assertEqual(set(POLICY.VERSIONS), {"7.1.5", "7.0.9", "6.9.12"})

    def test_project_name_stays_on_the_joowp13_prefix(self):
        self.assertEqual(POLICY.assert_project("joowp13-ab12cd34"), "joowp13-ab12cd34")
        for name in ("joowp-sdk-test", "joowp-sdk-plain", "joowp-sdk-smoke", "wordpress", ""):
            with self.assertRaises(ValueError):
                POLICY.assert_project(name)

    def test_site_url_accepts_only_loopback_http(self):
        self.assertEqual(POLICY.assert_site_url("http://127.0.0.1:18620/"), "http://127.0.0.1:18620")
        for url in (
            "http://192.168.10.4/",
            "http://192.168.10.100:80/",
            "https://127.0.0.1:18620",
            "http://example.test",
            "http://127.0.0.1:18620/wp-admin",
            "http://user:secret@127.0.0.1:18620",
        ):
            with self.assertRaises(ValueError):
                POLICY.assert_site_url(url)

    def test_images_are_version_specific_and_not_existing_sdk_tags(self):
        self.assertEqual(POLICY.image_for("7.1.5"), "wordpress:7.1.5-php8.5-apache")
        self.assertEqual(POLICY.image_for("7.0.9"), "joowp13-wordpress:7.0.9-php8.5")
        self.assertTrue(POLICY.needs_tarball("6.9.12"))
        self.assertFalse(POLICY.needs_tarball("7.1.5"))
        with self.assertRaises(ValueError):
            POLICY.assert_wordpress_image("joowp-sdk-wordpress:7.0.9")
        with self.assertRaises(ValueError):
            POLICY.assert_consumer_image("joowp-sdk-php:8.5")

    def test_env_file_is_private_and_stores_hex_passwords(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "env"
            POLICY.write_env(path, "joowp13-local", 18620, "7.1.5", "wordpress:7.1.5-php8.5-apache")
            mode = stat.S_IMODE(path.stat().st_mode)
            text = path.read_text(encoding="utf-8")
            self.assertEqual(mode, 0o600)
            self.assertIn("WP_FIXTURE_SITE_URL=http://127.0.0.1:18620\n", text)
            self.assertNotIn("192.168.", text)
            self.assertRegex(text, r"WP_FIXTURE_DB_PASSWORD=[0-9a-f]{48}\n")
            POLICY.append_env(str(path), "WP_FIXTURE_ADMIN_APP_PASSWORD", "abcd efgh ijkl mnop")
            stored = path.read_text(encoding="utf-8")
            self.assertIn("WP_FIXTURE_ADMIN_APP_PASSWORD=abcdefghijklmnop\n", stored)
            with self.assertRaises(ValueError):
                POLICY.append_env(str(path), "WP_FIXTURE_ADMIN_APP_PASSWORD", "short")

    def test_seed_report_requires_the_catalog(self):
        users = "\n".join(
            ["user_login,roles"]
            + [f"{login},{spec['role']}" for login, spec in POLICY.REQUIRED_USERS.items()]
        )
        roles = "\n".join(sorted(POLICY.REQUIRED_ROLES))
        POLICY.assert_seed_report(users + "\n---roles---\n" + roles + "\n")
        with self.assertRaises(ValueError):
            POLICY.assert_seed_report(users + "\n---roles---\nadministrator\n")

    def test_redact_removes_fixture_secrets(self):
        secret = "c0ffee" + "12345678"
        text = POLICY.redact(f"password={secret} tail", [secret])
        self.assertEqual(text, "password=*** tail")
        self.assertNotIn(secret, text)

    def test_compose_file_publishes_loopback_only(self):
        text = (ROOT / "compose.disposable.yaml").read_text(encoding="utf-8")
        self.assertIn('127.0.0.1:${WP_FIXTURE_PORT:?}:80', text)
        self.assertIn("$$_SERVER['HTTP_HOST']", text)
        self.assertNotIn("$_SERVER", text.replace("$$_SERVER", ""))
        self.assertNotIn("0.0.0.0", text)
        self.assertNotIn("joowp-sdk", text)
        self.assertNotIn("3306:3306", text)

    def test_orchestrator_names_its_compose_project(self):
        text = (ROOT / "tools" / "disposable-wordpress").read_text(encoding="utf-8")
        self.assertIn("--project-name", text)
        self.assertNotIn("joowp-sdk", text)
        for line in text.splitlines():
            if "docker compose" in line:
                self.assertIn("--project-name", line)

    def test_seed_script_contains_every_catalog_user(self):
        text = (ROOT / "docker" / "wordpress" / "seed-site.sh").read_text(encoding="utf-8")
        for login, spec in POLICY.REQUIRED_USERS.items():
            self.assertIn(login, text)
            self.assertIn(spec["email"], text)
            self.assertIn(spec["role"], text)

    def test_pick_port_returns_an_unused_loopback_port(self):
        port = POLICY.pick_port(18620, 18719)
        self.assertGreaterEqual(port, 18620)
        self.assertLessEqual(port, 18719)
        self.assertTrue(POLICY.port_is_free(port))

    def test_cli_rejects_a_production_url_without_echoing_it(self):
        result = subprocess.run(
            ["python3", str(POLICY_PATH), "check-url", "http://192.168.10.11/"],
            capture_output=True,
            text=True,
            check=False,
        )
        self.assertEqual(result.returncode, 2)
        self.assertNotIn("192.168.10.11", result.stderr)
        self.assertNotIn("192.168.10.11", result.stdout)


if __name__ == "__main__":
    unittest.main()
