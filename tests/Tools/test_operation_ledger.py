"""Regression tests for operation ownership in the reviewed API ledger."""

import csv
import importlib.machinery
import importlib.util
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch


ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / "tools/check-operation-ledger"
LOADER = importlib.machinery.SourceFileLoader("check_operation_ledger", str(SCRIPT))
SPEC = importlib.util.spec_from_loader(LOADER.name, LOADER)
if SPEC is None:
    raise RuntimeError("Could not load operation ledger checker.")
CHECKER = importlib.util.module_from_spec(SPEC)
LOADER.exec_module(CHECKER)


class OperationLedgerTest(unittest.TestCase):
    def test_abilities_root_and_operations_belong_to_abilities_phase(self):
        self.assertEqual(CHECKER.owner_phase("REST", "GET /wp-abilities/v1"), "JOOWP-4")
        self.assertEqual(CHECKER.owner_phase("REST", "POST /wp-abilities/v1/abilities/x/run"), "JOOWP-4")
        self.assertEqual(CHECKER.owner_phase("Ability", "core/get-site-info"), "JOOWP-4")
        self.assertEqual(CHECKER.owner_phase("REST", "GET /wp/v2/posts"), "JOOWP-3")
        self.assertEqual(CHECKER.owner_phase("XML-RPC", "wp.getPosts"), "JOOWP-3")

    def test_reviewed_owner_cannot_silently_drift(self):
        with tempfile.TemporaryDirectory() as directory:
            ledger = Path(directory) / "operation-ledger.csv"
            with CHECKER.LEDGER.open(newline="") as source:
                rows = list(csv.DictReader(source))
            next(row for row in rows if row["protocol"] == "Ability")["owner_phase"] = "JOOWP-3"
            with ledger.open("w", newline="") as target:
                writer = csv.DictWriter(target, fieldnames=CHECKER.FIELDS, lineterminator="\n")
                writer.writeheader()
                writer.writerows(rows)
            with patch.object(CHECKER, "LEDGER", ledger):
                self.assertNotEqual(ledger.read_text(), CHECKER.build())


if __name__ == "__main__":
    unittest.main()
