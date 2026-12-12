#!/usr/bin/env python3
"""Read-only local branch and worktree retirement inventory.

Run in an authenticated clone after fetching origin. No refs or files are removed.
Do not publish the output: it can contain local paths and branch names.
"""
import argparse
import json
import os
import subprocess
from pathlib import Path


def git(root, *args):
    return subprocess.check_output(
        ["git", "-C", str(root), *args],
        env={**os.environ, "GIT_OPTIONAL_LOCKS": "0"},
        stderr=subprocess.PIPE,
    )


def worktrees(root):
    records = []
    for record in git(root, "worktree", "list", "--porcelain", "-z").split(b"\0\0"):
        fields = {}
        for entry in record.strip(b"\0").split(b"\0"):
            if not entry:
                continue
            key, _, value = os.fsdecode(entry).partition(" ")
            fields[key] = value if value else True
        if not fields:
            continue
        path = fields.get("worktree")
        row = {
            "path": path, "branch": fields.get("branch"), "head": fields.get("HEAD"),
            "locked": "locked" in fields, "prunable": "prunable" in fields,
            "detached": "detached" in fields, "bare": "bare" in fields,
            "dirty": None,
        }
        if path and not row["bare"] and not row["prunable"]:
            try:
                row["dirty"] = bool(git(path, "status", "--porcelain=v1", "-z",
                                        "--untracked-files=all", "--ignore-submodules=none"))
            except (subprocess.CalledProcessError, OSError):
                pass
        records.append(row)
    return records


def inventory(root, base):
    base_sha = git(root, "rev-parse", "--verify", base + "^{commit}").decode().strip()
    trees = worktrees(root)
    refs = git(root, "for-each-ref", "--format=%(refname)%09%(symref)",
               "refs/heads", "refs/remotes/origin").decode().splitlines()
    result = []
    for line in refs:
        ref, _, symbolic = line.partition("\t")
        if symbolic:
            continue
        local = ref.startswith("refs/heads/")
        short = ref.removeprefix("refs/heads/") if local else ref.removeprefix("refs/remotes/origin/")
        behind, ahead = map(int, git(root, "rev-list", "--left-right", "--count",
                                    base_sha + "..." + ref).split())
        local_ref = "refs/heads/" + short
        checked = [w for w in trees if w["branch"] == local_ref]
        # Check matching local refs even for remote branch candidates.
        local_exists = any(x.partition("\t")[0] == local_ref for x in refs)
        local_ahead = None
        if local_exists:
            local_ahead = int(git(root, "rev-list", "--count", ref + ".." + local_ref))
        if short in {"main", "upsellio-deploy"} or short.startswith("production-code-backups") or ref == base:
            state = "protected"
        elif ahead or local_ahead:
            state = "unique-history-review"
        elif checked:
            state = "checked-out-review"
        else:
            state = "ancestry-candidate-manual-review"
        result.append({"ref": ref, "ahead": ahead, "behind": behind,
                       "local_ahead_of_ref": local_ahead, "state": state,
                       "checked_out": bool(checked)})
    return {"base": base, "base_sha": base_sha, "branches": result, "worktrees": trees,
            "warning": "Candidates require PR, deployment, backup and dependency review. No deletion performed."}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--root", default=".")
    parser.add_argument("--base", default="refs/remotes/origin/main")
    args = parser.parse_args()
    root = Path(args.root).resolve()
    print(json.dumps(inventory(root, args.base), indent=2, ensure_ascii=True))


if __name__ == "__main__":
    main()
