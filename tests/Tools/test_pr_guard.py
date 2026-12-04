"""Regression checks for the standalone SDK pull request guard."""

import importlib.util
from pathlib import Path
import unittest


ROOT = Path(__file__).resolve().parents[2]
SCRIPT = ROOT / ".github/pr_guard.py"
SPEC = importlib.util.spec_from_file_location("pr_guard", SCRIPT)
if SPEC is None or SPEC.loader is None:
    raise RuntimeError("Could not load pull request guard")
GUARD = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(GUARD)


class PullRequestGuardTest(unittest.TestCase):
    def test_reviewed_template_hash_matches_file(self):
        template = (ROOT / ".github/pull_request_template.md").read_text()
        self.assertEqual(GUARD.template_problems(template), [])

    def test_hidden_required_heading_cannot_satisfy_structure(self):
        template = "## Jira\n\n## What\n"
        body = "## Jira\nTicket: [JOOWP-7](https://example.test/JOOWP-7)\n<!--\n## What\nHidden\n-->"
        self.assertTrue(GUARD.structure_problems(template, body))

    def test_visible_sections_pass_structure_check(self):
        template = "## Jira\n\n## What\n"
        body = "## Jira\nTicket: [JOOWP-7](https://example.test/JOOWP-7)\n\n## What\nVisible"
        self.assertEqual(GUARD.structure_problems(template, body), [])


if __name__ == "__main__":
    unittest.main()
