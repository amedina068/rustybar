"""Makes the GitHub issues of a failed weekly run.

compat-weekly.yml runs:

    python3 -m harness.issues <results.json> [run url]

It writes a JSON list of {"title", "body"} to stdout: one issue for each SDK
and failed check. The workflow opens each issue with `gh issue create`,
unless an open issue has the same title.
"""

from __future__ import annotations

import json
import sys
from typing import Any


def build(results: dict[str, Any], run_url: str) -> list[dict[str, str]]:
    groups: dict[tuple[str, str], list[dict[str, Any]]] = {}
    for row in results.get("rows", []):
        if row.get("status") == "fail":
            groups.setdefault((row["sdk"], row["check"]), []).append(row)

    versions = {}
    for case_versions in (results.get("versions") or {}).values():
        versions.update(case_versions)

    made = []
    for (sdk, check), rows in groups.items():
        lines = [
            f"The weekly SDK compat run failed the check `{check}` for {sdk}.",
            "",
            f"- Image: `{results.get('image', '?')}`",
            f"- Run: {run_url or '(no URL)'}",
        ]
        package_versions = [f"{name} {version}" for name, version in sorted(versions.items()) if name in sdk or sdk in name]
        if package_versions:
            lines.append(f"- SDK versions: {', '.join(package_versions)}")
        lines += ["", "| Target | Scenario | Message |", "|---|---|---|"]
        for row in rows[:20]:
            message = str(row.get("message", "")).replace("|", "\\|").replace("\n", " ")
            lines.append(f"| {row['target']} | {row['scenario']} | {message} |")
        if len(rows) > 20:
            lines.append(f"\n{len(rows) - 20} more targets failed this check. Read results.md of the run.")
        lines += [
            "",
            "To run this case on your machine, read compat/README.md (\"Run one case\").",
            "If the SDK changed its protocol, correct the ingest. If the case is wrong, correct the case.",
        ]
        made.append({"title": f"compat-weekly: {sdk} fails {check}", "body": "\n".join(lines)})
    return made


def main(argv: list[str]) -> int:
    if not argv:
        print("Usage: python3 -m harness.issues <results.json> [run url]", file=sys.stderr)
        return 2
    with open(argv[0], encoding="utf-8") as handle:
        results = json.load(handle)
    print(json.dumps(build(results, argv[1] if len(argv) > 1 else ""), indent=2))
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
