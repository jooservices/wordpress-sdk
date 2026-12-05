"""PR guard: a pull request follows the one template, links its Jira ticket and carries no AI trace.

Standard library only, so CI can run this file directly. The rules come from the project's own `.ai/project.json`: ticketKeyRegex, commitMessage.regex and
identity (name, email, forbiddenTraces).
"""

from __future__ import annotations

import argparse
import hashlib
import json
import re
import subprocess
import sys
from pathlib import Path
from typing import Any

TEMPLATE_NAME = "pull_request_template.md"
COMMENT = re.compile(r"<!--.*?-->", re.DOTALL)
BOT_BLOCK = re.compile(
    r"<!-- This is an auto-generated comment: [^>]*? by coderabbit\.ai -->.*?<!-- end of auto-generated comment: [^>]*? by coderabbit\.ai -->",
    re.DOTALL,
)  # the review bot appends its summary to the description; the guard reads only what a person wrote
PLACEHOLDER_KEY = re.compile(r"\b[A-Z][A-Z0-9]*-0+\b")
PLACEHOLDER_CONTENT = re.compile(r"(?im)^\s*(?:[-*]\s*)?(?:TODO|TBD|TBC|WIP)\b")
UNFINISHED_EVIDENCE = re.compile(
    r"(?im)^[ \t]*(?:[-*][ \t]*)?(?:run[ \t]+|will[ \t]+run[ \t]+|to[ \t]+run[ \t]+|pending\b|not[ \t]+run\b|tests?[ \t]+pending\b|ci[ \t]+pending\b)"
)
TEMPLATE_SHA256 = "b4c7219e7dd0775374ceef27dab585560e51914e485b65ecb335cffc96fccfcf"  # sha256 of the reviewed project template
JIRA_BASE = re.compile(r"^Ticket:\s*\[[^\]]+\]\((https?://\S*?)[A-Z][A-Z0-9]*-0+\)\s*$", re.MULTILINE)
TICKET_LINE = re.compile(r"^Ticket:\s*\[([^\]]+)\]\((https?://[^)\s]+)\)\s*$", re.MULTILINE)


def headings(template: str) -> list[str]:
    return [line for line in template.splitlines() if line.startswith("## ")]


def sections(body: str) -> dict[str, str]:
    """The text under each `## ` heading, in order; comments removed."""
    found: dict[str, list[str]] = {}
    current: str | None = None
    for line in COMMENT.sub("", body.replace("\r\n", "\n")).splitlines():
        if line.startswith("## "):
            current = line.rstrip()
            found.setdefault(current, [])
        elif current is not None:
            found[current].append(line)
    return {heading: "\n".join(lines).strip() for heading, lines in found.items()}


def structure_problems(template: str, body: str) -> list[str]:
    wanted = headings(template)
    visible = COMMENT.sub("", body.replace("\r\n", "\n"))
    present = [line.rstrip() for line in visible.splitlines() if line.startswith("## ")]
    if present != wanted:
        return [f"the description must have exactly these sections in this order: {', '.join(item[3:] for item in wanted)}"]
    problems = []
    for heading, content in sections(visible).items():
        if not content:
            problems.append(f"the section '{heading[3:]}' is empty")
        elif PLACEHOLDER_CONTENT.search(content):
            problems.append(f"the section '{heading[3:]}' contains a placeholder")
        elif heading in ("## Tests", "## Verification") and UNFINISHED_EVIDENCE.search(content):
            problems.append(f"the section '{heading[3:]}' needs completed local evidence")
    return problems


def template_problems(template: str) -> list[str]:
    """Reject unreviewed edits to the project's PR template."""
    return (
        []
        if hashlib.sha256(template.encode("utf-8")).hexdigest() == TEMPLATE_SHA256
        else ["the pull request template differs from the reviewed project template"]
    )


def ticket_problems(profile: dict[str, Any], body: str, title: str, branch: str, jira_base: str = "") -> list[str]:
    jira = sections(body).get("## Jira", "")
    lines = TICKET_LINE.findall(jira)
    match = TICKET_LINE.search(jira)
    if match is None:
        return ["the Jira section needs a line `Ticket: [KEY](https://...)`"]
    if len(lines) != 1 or len(jira.splitlines()) != 1:
        return ["the Jira section must contain exactly one ticket link"]
    key = match.group(1)
    pattern = profile["ticketKeyRegex"]
    if not re.fullmatch(pattern, key) or PLACEHOLDER_KEY.fullmatch(key):
        return [f"'{key}' is not a real ticket key"]
    if jira_base and match.group(2) != f"{jira_base}{key}":
        return [f"the ticket link must point to {key} in Jira ({jira_base}{key})"]
    problems = []
    for where, text in (("PR title", title), ("branch name", branch)):
        keys = re.findall(pattern, text)
        if keys != [key]:
            problems.append(f"the {where} must contain only the ticket {key}")
    return problems


def trace_problems(profile: dict[str, Any], texts: dict[str, str]) -> list[str]:
    problems = []
    for where, text in texts.items():
        for pattern in profile["identity"]["forbiddenTraces"]:
            found = re.search(pattern, text)
            if found:
                problems.append(f"{where} carries a forbidden trace ({found.group(0).strip()!r}); it must not mention AI")
    return problems


def check_pull_request(profile: dict[str, Any], template: str, title: str, body: str, branch: str) -> list[str]:
    body = BOT_BLOCK.sub("", body)
    problems = [] if re.fullmatch(profile["commitMessage"]["regex"], title) else [f"the PR title does not match the commit format: {title}"]
    base = JIRA_BASE.search(template)
    problems += (
        template_problems(template)
        + structure_problems(template, body)
        + ticket_problems(profile, body, title, branch, base.group(1) if base else "")
    )
    return problems + trace_problems(profile, {"the PR title": title, "the PR description": body})


def check_commits(profile: dict[str, Any], revisions: str, repo: Path) -> list[str]:
    """Every commit of the range has the project's author and committer and a message without a trace."""
    identity = profile["identity"]
    result = subprocess.run(
        ["git", "-C", str(repo), "log", "--format=%H%x00%an%x00%ae%x00%cn%x00%ce%x00%B%x01", revisions],
        capture_output=True,
        text=True,
        check=True,
    )
    problems = []
    for record in (item.strip("\n") for item in result.stdout.split("\x01") if item.strip("\n")):
        sha, an, ae, cn, ce, message = record.split("\0", 5)
        for label, name, email in (("author", an, ae), ("committer", cn, ce)):
            if (name, email) != (identity["name"], identity["email"]):
                problems.append(f"commit {sha[:12]}: {label} is '{name} <{email}>', not '{identity['name']} <{identity['email']}>'")
        problems += [f"commit {sha[:12]}: {problem}" for problem in trace_problems(profile, {"the message": message})]
    return problems


def run_check(args: argparse.Namespace) -> int:
    profile = json.loads(Path(args.profile).read_text(encoding="utf-8"))
    template = Path(args.template).read_text(encoding="utf-8")
    event = json.loads(Path(args.event).read_text(encoding="utf-8"))["pull_request"]
    problems = check_pull_request(profile, template, event["title"], event.get("body") or "", event["head"]["ref"])
    if args.commits:
        problems += check_commits(profile, args.commits, Path(args.repo))
    for problem in problems:
        print(f"pr-guard: {problem}", file=sys.stderr)
    print("pr-guard: OK" if not problems else f"pr-guard: {len(problems)} problem(s)")
    return 1 if problems else 0


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(
        prog="pr-guard",
        description="Check a pull request against the project template and identity.",
    )
    commands = parser.add_subparsers(dest="command", required=True)
    check = commands.add_parser("check", help="check the pull request of a GitHub event file")
    check.add_argument("--event", required=True, help="the GitHub event JSON (GITHUB_EVENT_PATH)")
    check.add_argument("--profile", default=".ai/project.json")
    check.add_argument("--template", default=f".github/{TEMPLATE_NAME}")
    check.add_argument("--commits", help="a revision range such as BASE..HEAD whose commits are checked too")
    check.add_argument("--repo", default=".")
    return parser


def main(argv: list[str] | None = None) -> int:
    args = build_parser().parse_args(argv)
    return run_check(args)


if __name__ == "__main__":
    raise SystemExit(main())
