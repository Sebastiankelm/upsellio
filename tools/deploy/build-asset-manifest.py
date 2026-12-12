#!/usr/bin/env python3
"""Build a manual-only DevOps Bridge schema-2 asset manifest from a reviewed plan.

No network calls, repository writes, uploads, or deployment. The live inventory
is not a complete filesystem listing; a planned addition still needs a live
absence check by the bridge and an administrator's review.
"""
import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path

PREFIX = "wp-content/themes/upsellio/"
MAX_BYTES = 1048576
BACKEND = {"assets/css/crm-redesign.css", "assets/css/crm-shell.css",
           "assets/css/crm-app-inbox.css"}
PATH = re.compile(r"(?:assets/)?(?:css|js)/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*\.(?:css|js)\Z")
SHA256 = re.compile(r"[a-f0-9]{64}\Z")
COMMIT = re.compile(r"[a-f0-9]{40}\Z")
REQUEST = re.compile(r"[A-Za-z0-9_-]{12,80}\Z")


def require(ok, message):
    if not ok:
        raise ValueError(message)


def git(repo, *args):
    return subprocess.check_output(["git", "-C", str(repo), *args],
                                   stderr=subprocess.PIPE)


def blob_at(repo, commit, path):
    full = PREFIX + path
    entries = git(repo, "ls-tree", "-z", commit, "--", full)
    if not entries:
        return None
    rows = entries.rstrip(b"\0").split(b"\0")
    require(len(rows) == 1, "Ambiguous Git path")
    meta, sep, name = rows[0].partition(b"\t")
    mode, kind, blob = meta.split()
    require(sep and name == full.encode() and mode in (b"100644", b"100755")
            and kind == b"blob", "Not a regular Git asset: " + path)
    size = int(git(repo, "cat-file", "-s", blob.decode()))
    require(0 <= size <= MAX_BYTES, "Asset exceeds 1 MiB: " + path)
    return git(repo, "cat-file", "blob", blob.decode())


def build(repo, commit, request_id, plan, live):
    require(isinstance(commit, str) and COMMIT.fullmatch(commit), "Use exact commit SHA")
    require(isinstance(request_id, str) and REQUEST.fullmatch(request_id), "Invalid request ID")
    require(git(repo, "cat-file", "-t", commit).strip() == b"commit", "Not a commit")
    require(subprocess.run(["git", "-C", str(repo), "merge-base", "--is-ancestor",
                            commit, "refs/remotes/origin/main"],
                           stdout=subprocess.DEVNULL, stderr=subprocess.PIPE).returncode == 0,
            "Commit is not on locally fetched origin/main")
    require(isinstance(live, dict) and live.get("configured") is True
            and live.get("file_mod_allowed") is True and live.get("recovery_required") is False
            and live.get("status") == "http_ok" and live.get("message") == "No pending deployment."
            and isinstance(live.get("manifest_schemas"), list) and 2 in live["manifest_schemas"]
            and live.get("automatic_asset_operations") is False,
            "Live Bridge is not ready for manual schema 2")
    inventory = live.get("files_sha256")
    require(isinstance(inventory, dict), "Missing live hash inventory")
    require(isinstance(plan, list) and 1 <= len(plan) <= 12, "Select 1–12 assets")
    rows, seen = [], set()
    for entry in plan:
        require(isinstance(entry, dict) and set(entry) == {"path", "op", "before"},
                "Plan entries must contain path, op, before only")
        path, op, before = entry["path"], entry["op"], entry["before"]
        require(isinstance(path, str) and len(path) <= 180 and PATH.fullmatch(path)
                and path not in BACKEND and path not in seen, "Forbidden or duplicate asset")
        require(op in ("add", "replace", "delete"), "Invalid operation")
        seen.add(path)
        if op == "add":
            require(before is None and path not in inventory,
                    "Addition conflicts with existing live hash: " + path)
        else:
            require(isinstance(before, str) and SHA256.fullmatch(before)
                    and inventory.get(path) == before,
                    "Reviewed before hash differs from live inventory: " + path)
        raw = blob_at(repo, commit, path)
        if op == "delete":
            require(raw is None, "Deletion target still exists in reviewed commit: " + path)
            after = None
        else:
            require(raw is not None, "Candidate asset missing in commit: " + path)
            after = hashlib.sha256(raw).hexdigest()
            require(before != after, "Unchanged asset: " + path)
        rows.append({"path": path, "op": op, "before": before, "after": after})
    manifest = {"schema": 2, "request_id": request_id, "commit": commit, "files": rows}
    require(len(json.dumps(manifest, separators=(",", ":")).encode()) <= 32768,
            "Manifest exceeds 32 KiB")
    return manifest


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo-root", type=Path, default=Path("."))
    parser.add_argument("--commit", required=True)
    parser.add_argument("--request-id", required=True)
    parser.add_argument("--plan", type=Path, required=True,
                        help="Private JSON list of explicitly reviewed path/op/before entries")
    parser.add_argument("--live-status", type=Path, required=True,
                        help="Fresh private JSON object from meta.upsellio_devops_status")
    args = parser.parse_args()
    plan = json.loads(args.plan.read_text(encoding="utf-8"))
    live = json.loads(args.live_status.read_text(encoding="utf-8"))
    result = build(args.repo_root, args.commit, args.request_id, plan, live)
    print(json.dumps(result, indent=2, ensure_ascii=True))


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, subprocess.SubprocessError) as exc:
        raise SystemExit("Manifest rejected: " + (str(exc) if isinstance(exc, ValueError)
                                                 else type(exc).__name__)) from None
