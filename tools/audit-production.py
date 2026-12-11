#!/usr/bin/env python3
"""Compare a verified DevOps Bridge inventory with a checkout; never deploy or delete."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--baseline", default="docs/production-baseline.json")
    parser.add_argument("--root", default=".")
    parser.add_argument("--strict", action="store_true", help="Fail when production and checkout differ")
    parser.add_argument("--check-hygiene", action="store_true", help="Reject tracked generated artifacts")
    args = parser.parse_args()
    root = Path(args.root).resolve()
    data = json.loads((root / args.baseline).read_text(encoding="utf-8"))
    theme = (root / data["theme_root"]).resolve()
    if not theme.is_relative_to(root):
        raise SystemExit("Invalid theme root")
    counts = {"match": 0, "different": 0, "missing": 0}
    print("Production inventory:", data["checked_utc"], data["production_revision"])
    for name, expected in sorted(data["files_sha256"].items()):
        path = (theme / name).resolve()
        if not path.is_relative_to(theme):
            raise SystemExit("Unsafe inventory path: " + name)
        if not path.is_file():
            state = "missing"
        else:
            state = "match" if hashlib.sha256(path.read_bytes()).hexdigest() == expected else "different"
        counts[state] += 1
        if state != "match":
            print(state.upper(), name)
    print("SUMMARY:", json.dumps(counts, sort_keys=True))
    forbidden = []
    if args.check_hygiene:
        tracked = subprocess.check_output(["git", "-C", str(root), "ls-files", "-z"]).decode("utf-8").split("\0")
        for name in filter(None, tracked):
            parts = name.split("/")
            if any(part in {".npm-cache", "node_modules", ".worktrees", "__pycache__", ".lighthouseci"} for part in parts) or name.startswith(("reports/", "worktrees/")) or name == "blog-fix.php":
                forbidden.append(name)
        for name in forbidden:
            print("TRACKED GENERATED ARTIFACT", name)
    return int(bool(forbidden) or (args.strict and (counts["different"] or counts["missing"])))

if __name__ == "__main__":
    sys.exit(main())
