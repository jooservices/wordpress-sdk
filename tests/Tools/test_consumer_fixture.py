"""The package-consumer checker loads an installed SDK and rejects remote URLs."""

import json
import os
import subprocess
import tempfile
import textwrap
import unittest
from pathlib import Path


ROOT = Path(__file__).resolve().parents[2]
CHECKER = ROOT / "tools" / "consumer-fixture.php"
PHP = os.environ.get("PHP_BINARY", "php")


def write_consumer(directory: Path, package_name: str) -> Path:
    vendor = directory / "vendor"
    composer = vendor / "composer"
    composer.mkdir(parents=True)
    installed = {"packages": [{"name": package_name, "version": "dev-main"}]}
    (composer / "installed.json").write_text(json.dumps(installed), encoding="utf-8")
    (vendor / "autoload.php").write_text(
        textwrap.dedent(
            """\
            <?php
            namespace JOOservices\\WordPressSdk {
                final class SiteClient {
                    public function __construct(public string $siteUrl) {}
                }
            }
            """
        ),
        encoding="utf-8",
    )
    return vendor / "autoload.php"


class ConsumerFixtureTest(unittest.TestCase):
    def test_checker_requires_private_credentials_file_after_package_validation(self):
        with tempfile.TemporaryDirectory() as directory:
            autoload = write_consumer(Path(directory), "jooservices/wordpress-sdk")
            result = subprocess.run(
                [PHP, str(CHECKER), str(autoload), "http://127.0.0.1:18620", str(Path(directory) / "missing.json")],
                capture_output=True,
                text=True,
                check=False,
                env={"PATH": os.environ.get("PATH", "")},
            )
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("private credentials file is missing", result.stderr)

    def test_checker_rejects_a_remote_url_without_echoing_it(self):
        with tempfile.TemporaryDirectory() as directory:
            autoload = write_consumer(Path(directory), "jooservices/wordpress-sdk")
            remote = "http://192.168.10.4"
            result = subprocess.run(
                [PHP, str(CHECKER), str(autoload), remote, str(Path(directory) / "missing.json")],
                capture_output=True,
                text=True,
                check=False,
                env={"PATH": os.environ.get("PATH", "")},
            )
        self.assertNotEqual(result.returncode, 0)
        self.assertNotIn(remote, result.stderr)
        self.assertNotIn(remote, result.stdout)

    def test_checker_rejects_a_fixture_secret_in_the_environment(self):
        with tempfile.TemporaryDirectory() as directory:
            autoload = write_consumer(Path(directory), "jooservices/wordpress-sdk")
            env = {"PATH": os.environ.get("PATH", ""), "WP_FIXTURE_DB_PASSWORD": "not-printed-secret-value"}
            result = subprocess.run(
                [PHP, str(CHECKER), str(autoload), "http://127.0.0.1:18620", str(Path(directory) / "missing.json")],
                capture_output=True,
                text=True,
                check=False,
                env=env,
            )
        self.assertNotEqual(result.returncode, 0)
        self.assertNotIn("not-printed-secret-value", result.stderr)
        self.assertIn("fixture secret", result.stderr)

    def test_checker_rejects_a_vendor_directory_without_the_sdk(self):
        with tempfile.TemporaryDirectory() as directory:
            autoload = write_consumer(Path(directory), "other/package")
            result = subprocess.run(
                [PHP, str(CHECKER), str(autoload), "http://127.0.0.1:18620", str(Path(directory) / "missing.json")],
                capture_output=True,
                text=True,
                check=False,
                env={"PATH": os.environ.get("PATH", "")},
            )
        self.assertNotEqual(result.returncode, 0)
        self.assertIn("missing jooservices/wordpress-sdk", result.stderr)


if __name__ == "__main__":
    unittest.main()
