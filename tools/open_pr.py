#!/usr/bin/env python3
"""Validate a ticket PR locally before asking GitHub to create it."""

from __future__ import annotations

import argparse
import json
from pathlib import Path
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / ".github"))
import pr_guard  # noqa: E402  -- the existing CI guard is the single rule source


class PreflightError(Exception):
    """A local PR requirement was not met."""


def git(*arguments: str) -> str:
    result = subprocess.run(
        ["git", "-C", str(ROOT), *arguments],
        capture_output=True,
        text=True,
        check=False,
    )
    if result.returncode != 0:
        raise PreflightError(result.stderr.strip() or f"git {arguments[0]} failed")
    return result.stdout.strip()


def content_problems(
    profile: dict,
    template: str,
    branch: str,
    title: str,
    body: str,
    commits: list[str],
) -> list[str]:
    """Apply the CI guard and require every commit to match the branch ticket."""
    problems = pr_guard.check_pull_request(profile, template, title, body, branch)
    keys = re.findall(profile["ticketKeyRegex"], branch)
    if len(keys) != 1:
        return problems + ["branch must contain exactly one Jira ticket key"]
    ticket = keys[0]
    pattern = profile["commitMessage"]["regex"]
    if not commits:
        problems.append("branch has no commits beyond develop")
    for subject in commits:
        if re.fullmatch(pattern, subject) is None:
            problems.append(f"commit subject does not match the project format: {subject}")
        if re.findall(profile["ticketKeyRegex"], subject) != [ticket]:
            problems.append(f"commit subject must contain only {ticket}: {subject}")
    return problems


def preflight(body_file: Path) -> tuple[str, str, Path]:
    """Return validated branch, title and absolute body path, or fail locally."""
    profile = json.loads((ROOT / ".ai/project.json").read_text(encoding="utf-8"))
    template = (ROOT / ".github/pull_request_template.md").read_text(encoding="utf-8")
    if git("status", "--porcelain"):
        raise PreflightError("working tree is not clean; commit or discard changes first")
    branch = git("symbolic-ref", "--quiet", "--short", "HEAD")
    if branch in profile["protectedBranches"]:
        raise PreflightError("open a ticket branch from develop, not a protected branch")
    if subprocess.run(
        ["git", "-C", str(ROOT), "merge-base", "--is-ancestor", "develop", "HEAD"],
        check=False,
        capture_output=True,
    ).returncode != 0:
        raise PreflightError("develop is not an ancestor of this ticket branch")
    path = body_file.expanduser().resolve()
    if not path.is_file():
        raise PreflightError(f"PR body file is missing: {path}")
    body = path.read_text(encoding="utf-8")
    title = git("log", "-1", "--format=%s")
    commits = git("log", "--format=%s", "develop..HEAD").splitlines()
    problems = content_problems(profile, template, branch, title, body, commits)
    problems += pr_guard.check_commits(profile, "develop..HEAD", ROOT)
    if problems:
        raise PreflightError("\n".join(problems))
    return branch, title, path


def create_command(branch: str, title: str, body_file: Path) -> list[str]:
    return [
        "gh", "pr", "create", "--base", "develop", "--head", branch,
        "--title", title, "--body-file", str(body_file),
    ]


def require_pushed_head(branch: str) -> None:
    """Prevent gh from prompting to publish a branch or opening a stale PR."""
    advertised = git("ls-remote", "--heads", "origin", branch)
    remote_head = advertised.split("\t", 1)[0] if advertised else ""
    if not remote_head:
        raise PreflightError("push this ticket branch to origin before opening its PR")
    if remote_head != git("rev-parse", "HEAD"):
        raise PreflightError("origin ticket branch differs from HEAD; push the current commit first")


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--body-file", required=True, type=Path, help="completed project PR template")
    parser.add_argument("--check", action="store_true", help="validate locally without creating a PR")
    args = parser.parse_args(argv)
    try:
        branch, title, body_file = preflight(args.body_file)
    except (PreflightError, OSError, ValueError) as error:
        print(f"open-pr: {error}", file=sys.stderr)
        return 1
    print(f"open-pr: preflight OK: {branch}: {title}")
    if args.check:
        return 0
    try:
        require_pushed_head(branch)
    except PreflightError as error:
        print(f"open-pr: {error}", file=sys.stderr)
        return 1
    try:
        return subprocess.run(create_command(branch, title, body_file), check=False).returncode
    except OSError as error:
        print(f"open-pr: could not run gh: {error}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
