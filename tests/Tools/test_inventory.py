"""Regression checks for the versioned WordPress external-API inventory."""

import csv
import importlib.machinery
import importlib.util
from pathlib import Path
import unittest


ROOT = Path(__file__).resolve().parents[2]
RESOURCES = ROOT / "resources" / "wordpress"
VERSIONS = ("7.1.5", "7.0.9", "6.9.12")


def load_tool(name: str):
    script = ROOT / "tools" / name
    loader = importlib.machinery.SourceFileLoader(name.replace("-", "_"), str(script))
    spec = importlib.util.spec_from_loader(loader.name, loader)
    if spec is None:
        raise RuntimeError(f"Could not load {name}")
    module = importlib.util.module_from_spec(spec)
    loader.exec_module(module)
    return module


class InventorySnapshotTest(unittest.TestCase):
    def test_every_version_has_all_snapshots(self):
        for version in VERSIONS:
            for suffix in ("source", "rest", "xmlrpc", "abilities", "core-source"):
                self.assertTrue(
                    (RESOURCES / f"{version}-{suffix}.json").is_file(),
                    f"missing {version}-{suffix}.json",
                )

    def test_operation_ledger_is_the_exact_union(self):
        checker = load_tool("check-operation-ledger")
        ledger = RESOURCES / "operation-ledger.csv"
        self.assertEqual(ledger.read_text(encoding="utf-8"), checker.build())

    def test_ledger_assigns_core_classification_and_no_empty_registration(self):
        with (RESOURCES / "operation-ledger.csv").open(newline="") as stream:
            rows = list(csv.DictReader(stream))
        self.assertGreater(len(rows), 0)
        for row in rows:
            self.assertEqual(row["classification"], "core", row["operation"])
            self.assertNotEqual(row["registered_versions"], "", row["operation"])

    def test_media_ticket_classifies_only_its_nine_rest_operations(self):
        import json

        coverage = json.loads((RESOURCES / "operation-coverage.json").read_text())
        ticket = next(item for item in coverage["tickets"] if item["ticket"] == "JOOWP-17")
        with (RESOURCES / "operation-ledger.csv").open(newline="") as stream:
            rows = list(csv.DictReader(stream))
        implemented = [row for row in rows if row["owner"] == "JOOWP-17"]
        self.assertEqual(len(implemented), 9)
        self.assertEqual({row["operation"] for row in implemented}, set(ticket["operations"]))
        self.assertTrue(all(row["surface"] == "REST" and row["status"] == "implemented" for row in implemented))

    def test_snapshots_are_coherent(self):
        checker = load_tool("check-inventory")
        self.assertEqual(checker.validate_snapshots(), [])
        self.assertEqual(checker.check_ledger(), [])
        self.assertEqual(checker.check_traces(), [])

    def test_advertised_surface_is_a_subset_of_registered_source(self):
        import json

        for version in VERSIONS:
            source = json.loads((RESOURCES / f"{version}-source.json").read_text())
            xmlrpc = json.loads((RESOURCES / f"{version}-xmlrpc.json").read_text())
            abilities = json.loads((RESOURCES / f"{version}-abilities.json").read_text())
            self.assertTrue(set(xmlrpc["methods"]).issubset(source["xmlrpc"]["methods"]))
            self.assertTrue(set(abilities["abilities"]).issubset(source["abilities"]["names"]))

    def test_release_manifest_checksums_are_well_formed(self):
        import json
        import re

        manifest = json.loads((RESOURCES / "versions.json").read_text())
        self.assertEqual([r["version"] for r in manifest["releases"]], list(VERSIONS))
        for release in manifest["releases"]:
            self.assertRegex(release["md5"], r"^[0-9a-f]{32}$")
            self.assertRegex(release["sha1"], r"^[0-9a-f]{40}$")
            self.assertRegex(release["sha256"], r"^[0-9a-f]{64}$")


if __name__ == "__main__":
    unittest.main()
