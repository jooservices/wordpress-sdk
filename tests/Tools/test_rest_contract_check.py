"""Deliberate route and schema drift checks for JOOWP-14."""

from copy import deepcopy
import importlib.machinery
import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / "tools" / "check-rest-contract"
LOADER = importlib.machinery.SourceFileLoader("check_rest_contract", str(SCRIPT))
SPEC = importlib.util.spec_from_loader(LOADER.name, LOADER)
if SPEC is None:
    raise RuntimeError("Could not load REST contract checker")
CHECKER = importlib.util.module_from_spec(SPEC)
LOADER.exec_module(CHECKER)


class RestContractCheckTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.version = "7.1.5"
        cls.contract = CHECKER.load(CHECKER.RESOURCES / "7.1.5-rest-contract.json")
        cls.rest = CHECKER.load(CHECKER.RESOURCES / "7.1.5-rest.json")
        cls.families = CHECKER.load(CHECKER.RESOURCES / "rest-families.json")

    def test_reviewed_contract_matches_core_inventory(self):
        self.assertEqual([], CHECKER.validate(self.version, self.contract, self.rest, self.families))

    def test_missing_method_and_unclassified_route_fail_validation(self):
        changed = deepcopy(self.contract)
        changed["routes"]["/wp/v2/posts"]["methods"] = ["GET"]
        changed["routes"]["/wp/v2/posts"]["family_id"] = 99
        problems = CHECKER.validate(self.version, changed, self.rest, self.families)
        self.assertTrue(any("methods differ" in problem for problem in problems))
        self.assertTrue(any("unclassified" in problem for problem in problems))

    def test_changed_schema_fails_candidate_comparison(self):
        changed = deepcopy(self.contract)
        changed["routes"]["/wp/v2/posts"]["schema"]["properties"]["title"]["type"] = "integer"
        self.assertFalse(CHECKER.compare(self.contract, changed))
        self.assertTrue(CHECKER.compare(self.contract, deepcopy(self.contract)))
        with tempfile.TemporaryDirectory() as directory:
            candidate = Path(directory) / "changed-contract.json"
            candidate.write_text(json.dumps(changed), encoding="utf-8")
            result = subprocess.run(
                [sys.executable, str(SCRIPT), "--compare", self.version, str(candidate)],
                capture_output=True, text=True, check=False,
            )
            self.assertEqual(1, result.returncode)
            self.assertIn("differs from the reviewed snapshot", result.stderr)


if __name__ == "__main__":
    unittest.main()
