"""The PR entrypoint must reject trivial mistakes before calling GitHub."""

import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch


ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "tools"))
import open_pr  # noqa: E402


PROFILE = json.loads((ROOT / ".ai/project.json").read_text(encoding="utf-8"))
TEMPLATE = (ROOT / ".github/pull_request_template.md").read_text(encoding="utf-8")
BRANCH = "feat/JOOWP-176-pr-preflight"
TITLE = "build(pr): Validate ticket PR before creation (JOOWP-176)"


def body(ticket: str = "JOOWP-176") -> str:
    values = {
        "Jira": f"Ticket: [{ticket}](https://jooservices.atlassian.net/browse/{ticket})",
        "Requirement": "Prevent avoidable PR guard errors before creation.",
        "What": "Validate the commit and completed PR body locally.",
        "Why": "CI feedback arrives after the PR has already opened.",
        "Out of scope": "No SDK runtime API change.",
        "Risk / decisions": "The existing CI guard remains the rule source.",
        "Tests": "Local preflight success and failure cases passed.",
        "Verification": "make precheck passed; make verify passed.",
    }
    return "\n\n".join(f"## {heading}\n\n{content}" for heading, content in values.items())


class OpenPrTest(unittest.TestCase):
    def problems(self, *, branch=BRANCH, title=TITLE, content=None, commits=None):
        return open_pr.content_problems(
            PROFILE, TEMPLATE, branch, title,
            body() if content is None else content,
            [TITLE] if commits is None else commits,
        )

    def test_valid_title_ticket_and_template_pass(self):
        self.assertEqual(self.problems(), [])

    def test_wrong_title_and_commit_format_fail_locally(self):
        problems = self.problems(title="JOOWP-176 ad hoc", commits=["JOOWP-176 ad hoc"])
        self.assertTrue(any("PR title" in problem for problem in problems))
        self.assertTrue(any("commit subject" in problem for problem in problems))

    def test_wrong_ticket_and_duplicate_branch_keys_fail_locally(self):
        problems = self.problems(branch="feat/JOOWP-176-JOOWP-177", content=body("JOOWP-177"))
        self.assertTrue(any("exactly one" in problem for problem in problems))
        self.assertTrue(any("PR title must contain only" in problem for problem in problems))

    def test_second_ticket_key_in_title_fails_locally(self):
        title = "build(pr): Validate JOOWP-177 and PR creation (JOOWP-176)"
        self.assertTrue(any("PR title must contain only" in p for p in self.problems(title=title)))

    def test_generic_tests_and_verification_fail_locally(self):
        content = body().replace("Local preflight success and failure cases passed.", "- Tests pending.")
        content = content.replace("make precheck passed; make verify passed.", "- Run make verify.")
        problems = self.problems(content=content)
        self.assertTrue(any("section 'Tests' needs completed local evidence" in p for p in problems))
        self.assertTrue(any("section 'Verification' needs completed local evidence" in p for p in problems))

    def test_completed_run_record_passes(self):
        content = body().replace(
            "make precheck passed; make verify passed.",
            "Run: make precheck passed; make verify passed.",
        )
        self.assertEqual(self.problems(content=content), [])

    def test_unfinished_later_line_fails(self):
        content = body().replace(
            "make precheck passed; make verify passed.",
            "make precheck passed.\n- Run make verify.",
        )
        self.assertTrue(any("section 'Verification' needs completed local evidence" in p for p in self.problems(content=content)))

    def test_extra_jira_link_fails_locally(self):
        content = body().replace("## Requirement", "Ticket: [JOOWP-177](https://jooservices.atlassian.net/browse/JOOWP-177)\n\n## Requirement")
        self.assertTrue(any("exactly one ticket link" in p for p in self.problems(content=content)))

    def test_missing_template_section_and_ticket_line_fail_locally(self):
        problems = self.problems(content="## Jira\n\nJOOWP-176\n\n## What\n\nChanges")
        self.assertTrue(any("exactly these sections" in problem for problem in problems))
        self.assertTrue(any("Ticket: [KEY]" in problem for problem in problems))

    def test_commit_from_different_ticket_fails_locally(self):
        problems = self.problems(commits=["build(pr): Change another ticket (JOOWP-177)"])
        self.assertTrue(any("must contain only JOOWP-176" in problem for problem in problems))

    def test_commit_with_second_ticket_fails_locally(self):
        problems = self.problems(commits=["build(pr): Change JOOWP-177 and validation (JOOWP-176)"])
        self.assertTrue(any("must contain only JOOWP-176" in problem for problem in problems))

    def test_no_commits_and_empty_section_fail_locally(self):
        problems = self.problems(commits=[], content=body().replace(
            "## Why\n\nCI feedback arrives after the PR has already opened.", "## Why\n\n",
        ))
        self.assertTrue(any("no commits" in problem for problem in problems))
        self.assertTrue(any("section 'Why' is empty" in problem for problem in problems))

    def test_check_mode_never_invokes_gh(self):
        with patch.object(open_pr, "preflight", return_value=(BRANCH, TITLE, Path("/tmp/pr.md"))):
            with patch.object(open_pr.subprocess, "run") as runner:
                self.assertEqual(open_pr.main(["--body-file", "/tmp/pr.md", "--check"]), 0)
                runner.assert_not_called()

    def test_failed_preflight_never_invokes_gh(self):
        with patch.object(open_pr, "preflight", side_effect=open_pr.PreflightError("invalid template")):
            with patch.object(open_pr.subprocess, "run") as runner:
                self.assertEqual(open_pr.main(["--body-file", "/tmp/pr.md"]), 1)
                runner.assert_not_called()

    def test_create_command_preserves_exact_title_head_and_body_file(self):
        command = open_pr.create_command(BRANCH, TITLE, Path("/tmp/pr.md"))
        self.assertEqual(command, [
            "gh", "pr", "create", "--base", "develop", "--head", BRANCH,
            "--title", TITLE, "--body-file", "/tmp/pr.md",
        ])

    def test_dirty_worktree_fails_before_any_git_or_gh_mutation(self):
        with patch.object(open_pr, "git", return_value=" M src/SiteClient.php") as git:
            with self.assertRaisesRegex(open_pr.PreflightError, "working tree is not clean"):
                open_pr.preflight(Path("/tmp/pr.md"))
            git.assert_called_once_with("status", "--porcelain")

    def test_branch_without_develop_ancestor_fails(self):
        with patch.object(open_pr, "git", side_effect=["", BRANCH]):
            with patch.object(open_pr.subprocess, "run") as runner:
                runner.return_value.returncode = 1
                with self.assertRaisesRegex(open_pr.PreflightError, "develop is not an ancestor"):
                    open_pr.preflight(Path("/tmp/pr.md"))

    def test_real_preflight_rules_accept_a_complete_body(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "pr.md"
            path.write_text(body(), encoding="utf-8")
            with patch.object(open_pr, "git", side_effect=["", BRANCH, TITLE, TITLE]):
                with patch.object(open_pr.subprocess, "run") as runner:
                    runner.return_value.returncode = 0
                    with patch.object(open_pr.pr_guard, "check_commits", return_value=[]):
                        self.assertEqual(open_pr.preflight(path), (BRANCH, TITLE, path))

    def test_unpushed_head_never_invokes_gh(self):
        with patch.object(open_pr, "preflight", return_value=(BRANCH, TITLE, Path("/tmp/pr.md"))):
            with patch.object(open_pr, "git", side_effect=["older\trefs/heads/" + BRANCH, "current"]):
                with patch.object(open_pr.subprocess, "run") as runner:
                    self.assertEqual(open_pr.main(["--body-file", "/tmp/pr.md"]), 1)
                    runner.assert_not_called()

    def test_missing_remote_branch_never_invokes_gh(self):
        with patch.object(open_pr, "preflight", return_value=(BRANCH, TITLE, Path("/tmp/pr.md"))):
            with patch.object(open_pr, "git", return_value=""):
                with patch.object(open_pr.subprocess, "run") as runner:
                    self.assertEqual(open_pr.main(["--body-file", "/tmp/pr.md"]), 1)
                    runner.assert_not_called()

    def test_matching_remote_head_invokes_gh_once(self):
        head = "a" * 40
        with patch.object(open_pr, "preflight", return_value=(BRANCH, TITLE, Path("/tmp/pr.md"))):
            with patch.object(open_pr, "git", side_effect=[head + "\trefs/heads/" + BRANCH, head]):
                with patch.object(open_pr.subprocess, "run") as runner:
                    runner.return_value.returncode = 0
                    self.assertEqual(open_pr.main(["--body-file", "/tmp/pr.md"]), 0)
                    runner.assert_called_once_with(
                        open_pr.create_command(BRANCH, TITLE, Path("/tmp/pr.md")), check=False,
                    )


if __name__ == "__main__":
    unittest.main()
