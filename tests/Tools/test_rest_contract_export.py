"""Regression tests for reviewed WordPress REST contract snapshots."""

import importlib.util
import io
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import xmlrpc.client


SCRIPT = Path(__file__).resolve().parents[2] / "tools/export-rest-contract.py"
SPEC = importlib.util.spec_from_file_location("export_rest_contract", SCRIPT)
if SPEC is None or SPEC.loader is None:
    raise RuntimeError("Could not load REST contract exporter.")
EXPORTER = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(EXPORTER)


class FakeOpener:
    def __init__(self, body: bytes):
        self.body = body
        self.request = None

    def open(self, request, timeout):
        self.request = request
        return io.BytesIO(self.body)


class RestContractExportTest(unittest.TestCase):
    def test_reads_running_version_from_wordpress_xmlrpc(self):
        payload = xmlrpc.client.dumps(({
            "software_version": {"value": "7.1.5"},
        },), methodresponse=True).encode()
        opener = FakeOpener(payload)

        self.assertEqual(
            EXPORTER.live_wordpress_version(opener, "http://127.0.0.1:18485", "user", "password"),
            "7.1.5",
        )
        self.assertEqual(opener.request.full_url, "http://127.0.0.1:18485/xmlrpc.php")

    def test_version_mismatch_preserves_existing_snapshot(self):
        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "6.9.12-rest-contract.json"
            output.write_text("reviewed snapshot\n")
            environment = {
                "WP_TEST_PORT": "18485",
                "WP_TEST_WP_VERSION": "6.9.12",
                "WP_TEST_ADMIN_USER": "user",
                "WP_TEST_APP_PASSWORD": "password",
            }
            with (patch.dict(os.environ, environment),
                  patch.object(EXPORTER.sys, "argv", ["export-rest-contract.py", str(output)]),
                  patch.object(EXPORTER, "live_wordpress_version", return_value="7.1.5")):
                with self.assertRaisesRegex(ValueError, "version mismatch"):
                    EXPORTER.main()

            self.assertEqual(output.read_text(), "reviewed snapshot\n")
            self.assertEqual(list(Path(directory).iterdir()), [output])

    def test_failed_replacement_preserves_existing_snapshot_and_cleans_temporary_file(self):
        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "rest-contract.json"
            output.write_text("reviewed snapshot\n")
            with patch.object(EXPORTER.os, "replace", side_effect=OSError("simulated failure")):
                with self.assertRaisesRegex(OSError, "simulated failure"):
                    EXPORTER.write_snapshot(output, "new snapshot\n")
            self.assertEqual(output.read_text(), "reviewed snapshot\n")
            self.assertEqual(list(Path(directory).iterdir()), [output])

    def test_successful_replacement_writes_complete_snapshot(self):
        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / "rest-contract.json"
            output.write_text("old\n")
            EXPORTER.write_snapshot(output, "new\n")
            self.assertEqual(output.read_text(), "new\n")
            self.assertEqual(list(Path(directory).iterdir()), [output])


if __name__ == "__main__":
    unittest.main()
