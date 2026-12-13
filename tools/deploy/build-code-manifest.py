#!/usr/bin/env python3
"""Build a reviewed schema-3 replacement manifest; never publish or deploy.

The live Bridge authoritatively checks repository privacy, branch protection,
permissions, recovery confirmation, target paths and current byte hashes.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess

THEME = "wp-content/themes/upsellio/"
THEME_PATHS = {
    "functions.php", "inc/routing.php", "ups-blog-core.php",
    "template-home-v2.php", "template-blog-v4.php", "template-blog-v4-alt.php",
    "template-kontakt-v5.php",
}
PLUGINS = {"upsellio-seo-tools", "upsellio-v3-production"}
PLUGIN_PATH = re.compile(r"plugins/(upsellio-seo-tools|upsellio-v3-production)/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.(?:php|css|js)\Z")
SHA256 = re.compile(r"[a-f0-9]{64}\Z")
COMMIT = re.compile(r"[a-f0-9]{40}\Z")
REQUEST = re.compile(r"[A-Za-z0-9_-]{12,80}\Z")


def require(ok, message):
    if not ok:
        raise ValueError(message)


def git(repo, *args):
    return subprocess.check_output(["git", "-C", str(repo), *args],
                                   stderr=subprocess.PIPE)


def source_path(path):
    if path in THEME_PATHS:
        return "theme", THEME + path
    m = PLUGIN_PATH.fullmatch(path)
    require(m and len(path) <= 180 and ".." not in path, "Forbidden code path")
    require(m[1] in PLUGINS, "Forbidden component")
    return m[1], "wp-content/" + path


def exact_blob(repo, commit, full):
    entries = git(repo, "ls-tree", "-z", commit, "--", full)
    require(entries, "Missing candidate path")
    rows = entries.rstrip(b"\0").split(b"\0")
    require(len(rows) == 1, "Ambiguous candidate path")
    meta, sep, name = rows[0].partition(b"\t")
    mode, kind, oid = meta.split()
    require(sep and name == full.encode() and kind == b"blob"
            and mode in (b"100644", b"100755"), "Not a regular Git file")
    require(0 <= int(git(repo, "cat-file", "-s", oid.decode())) <= 1048576,
            "Candidate exceeds 1 MiB")
    return git(repo, "cat-file", "blob", oid.decode())


def build(repo, commit, request_id, plan, live):
    require(isinstance(commit, str) and COMMIT.fullmatch(commit), "Use exact commit SHA")
    require(isinstance(request_id, str) and REQUEST.fullmatch(request_id), "Invalid request ID")
    require(git(repo, "cat-file", "-t", commit).strip() == b"commit", "Not a commit")
    require(subprocess.run(["git", "-C", str(repo), "merge-base", "--is-ancestor",
                            commit, "refs/remotes/origin/main"],
                           stdout=subprocess.DEVNULL, stderr=subprocess.PIPE).returncode == 0,
            "Commit is not on locally fetched origin/main")
    require(isinstance(live, dict) and live.get("configured") is True
            and live.get("file_mod_allowed") is True
            and live.get("recovery_required") is False
            and live.get("status") == "http_ok"
            and live.get("message") == "No pending deployment."
            and isinstance(live.get("manifest_schemas"), list)
            and 3 in live["manifest_schemas"]
            and live.get("manual_code_operations") == ["replace"]
            and live.get("automatic_code_operations") is False
            and live.get("code_requires_private_repository") is True,
            "Bridge is not ready for manual schema 3")
    inventory = live.get("code_inventory")
    require(isinstance(inventory, dict)
            and isinstance(inventory.get("files_sha256"), dict), "Missing code inventory")
    hashes = inventory["files_sha256"]
    require(isinstance(plan, list) and 1 <= len(plan) <= 8, "Select 1–8 replacements")
    rows, seen, component = [], set(), None
    for entry in plan:
        require(isinstance(entry, dict) and set(entry) == {"path", "op", "before"},
                "Plan entries must contain path, op, before only")
        path, op, before = entry["path"], entry["op"], entry["before"]
        require(isinstance(path, str) and path not in seen and op == "replace",
                "Only unique replacements are permitted")
        next_component, full = source_path(path)
        require(component is None or next_component == component, "One component per release")
        component = next_component
        require(isinstance(before, str) and SHA256.fullmatch(before)
                and hashes.get(path) == before, "Reviewed hash differs from live code inventory")
        if path.endswith(".php"):
            require(live.get("php_lint_available") is True, "Production PHP lint unavailable")
        after = hashlib.sha256(exact_blob(repo, commit, full)).hexdigest()
        require(after != before, "Unchanged candidate")
        rows.append({"path": path, "op": "replace", "before": before, "after": after})
        seen.add(path)
    result = {"schema": 3, "request_id": request_id, "commit": commit, "files": rows}
    require(len(json.dumps(result, separators=(",", ":")).encode()) <= 32768,
            "Manifest exceeds 32 KiB")
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--repo-root", type=Path, default=Path("."))
    parser.add_argument("--commit", required=True)
    parser.add_argument("--request-id", required=True)
    parser.add_argument("--plan", type=Path, required=True)
    parser.add_argument("--live-status", type=Path, required=True)
    args = parser.parse_args()
    result = build(args.repo_root, args.commit, args.request_id,
                   json.loads(args.plan.read_text(encoding="utf-8")),
                   json.loads(args.live_status.read_text(encoding="utf-8")))
    print(json.dumps(result, indent=2, ensure_ascii=True))


if __name__ == "__main__":
    try:
        main()
    except (ValueError, OSError, subprocess.SubprocessError) as exc:
        raise SystemExit("Manifest rejected: " + (str(exc) if isinstance(exc, ValueError)
                                                 else type(exc).__name__)) from None
