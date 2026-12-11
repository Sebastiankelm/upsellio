#!/usr/bin/env python3
"""Compare a verified DevOps Bridge inventory with a checkout; never deploy or delete."""
import argparse
import hashlib
import json
from pathlib import Path
import subprocess
import sys

def match_mode(content, expected):
    def digest(value):
        return hashlib.sha256(value).hexdigest()
    if digest(content) == expected:
        return "match"
    lf = content.replace(b"\r\n", b"\n")
    if digest(lf) == expected:
        return "LF"
    if digest(lf.replace(b"\n", b"\r\n")) == expected:
        return "CRLF"
    return None

def git(root, *args):
    return subprocess.check_output(["git", "-C", str(root), *args], stderr=subprocess.DEVNULL)

def recover(root, relative, expected, refs):
    # Inspect only tracked history reachable from reviewed, pinned revisions.
    # Return the first byte-verified source; no files are changed.
    history = git(root, "log", "--format=%H", *refs, "--", relative).decode().splitlines()
    for ref in dict.fromkeys(refs + history):
        try:
            content = git(root, "show", ref + ":" + relative)
        except subprocess.CalledProcessError:
            continue
        mode = match_mode(content, expected)
        if mode:
            return ref, mode
    return None

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--baseline", default="docs/production-baseline.json")
    parser.add_argument("--root", default=".")
    parser.add_argument("--strict", action="store_true", help="Fail when production and checkout differ byte-for-byte")
    parser.add_argument("--check-hygiene", action="store_true", help="Reject tracked generated artifacts")
    parser.add_argument("--history", action="store_true", help="Find byte-verified source in available pinned history")
    args = parser.parse_args()
    root = Path(args.root).resolve()
    data = json.loads((root / args.baseline).read_text(encoding="utf-8"))
    theme = (root / data["theme_root"]).resolve()
    if not theme.is_relative_to(root):
        raise SystemExit("Invalid theme root")
    refs = ["HEAD"]
    if args.history:
        for ref in data.get("candidate_revisions", []):
            if len(ref) != 40 or any(c not in "0123456789abcdef" for c in ref):
                raise SystemExit("Invalid candidate revision")
            try:
                git(root, "cat-file", "-e", ref + "^{commit}")
                refs.append(ref)
            except subprocess.CalledProcessError:
                print("CANDIDATE UNAVAILABLE", ref)
    counts = {"match": 0, "line_endings": 0, "different": 0, "missing": 0}
    history_counts = {"recovered": 0, "unresolved": 0}
    print("Production inventory:", data["checked_utc"], data["production_revision"])
    for name, expected in sorted(data["files_sha256"].items()):
        path = (theme / name).resolve()
        if not path.is_relative_to(theme):
            raise SystemExit("Unsafe inventory path: " + name)
        mode = match_mode(path.read_bytes(), expected) if path.is_file() else None
        state = "match" if mode == "match" else "line_endings" if mode else "different" if path.is_file() else "missing"
        counts[state] += 1
        if state != "match":
            print(state.upper(), name, mode or "")
        if args.history and state in ("different", "missing"):
            result = recover(root, path.relative_to(root).as_posix(), expected, refs)
            if result:
                history_counts["recovered"] += 1
                print("RECOVERED", name, *result)
            else:
                history_counts["unresolved"] += 1
                print("UNRESOLVED", name)
    print("SUMMARY:", json.dumps(counts, sort_keys=True))
    if args.history:
        print("HISTORY SUMMARY:", json.dumps(history_counts, sort_keys=True))
    forbidden = []
    if args.check_hygiene:
        tracked = git(root, "ls-files", "-z").decode("utf-8").split("\0")
        for name in filter(None, tracked):
            parts = name.split("/")
            if any(part in {".npm-cache", "node_modules", ".worktrees", "__pycache__", ".lighthouseci"} for part in parts) or name.startswith(("reports/", "worktrees/")) or name == "blog-fix.php":
                forbidden.append(name)
        for name in forbidden:
            print("TRACKED GENERATED ARTIFACT", name)
    return int(bool(forbidden) or (args.strict and (counts["line_endings"] or counts["different"] or counts["missing"])))

if __name__ == "__main__":
    sys.exit(main())
