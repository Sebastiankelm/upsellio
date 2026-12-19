#!/usr/bin/env python3
"""Read-only reconciliation of a fresh production inventory against exact Git blobs.
No deployment or deletion decisions. Missing inventory entries are unknown.
"""
import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path, PurePosixPath

def git(repo, *args):
    return subprocess.check_output(["git", "-C", str(repo), *args])

def reconcile(repo, commit, live):
    if not re.fullmatch(r"[0-9a-f]{40}", commit) or git(repo,"cat-file","-t",commit).strip()!=b"commit":
        raise ValueError("Exact commit required")
    if live.get("status")!="http_ok" or live.get("recovery_required") is not False:
        raise ValueError("Healthy production inventory required")
    inventory = dict(live["files_sha256"])
    for p,h in live["code_inventory"]["files_sha256"].items():
        if p in inventory and inventory[p]!=h:
            raise ValueError("Conflicting inventory")
        inventory[p]=h
    rows={}
    for p,h in sorted(inventory.items()):
        if not re.fullmatch(r"[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*",p) or any(x in (".","..") for x in p.split("/")) or not re.fullmatch(r"[a-f0-9]{64}",h):
            raise ValueError("Invalid inventory entry")
        full="wp-content/"+p if p.startswith("plugins/") else "wp-content/themes/upsellio/"+p
        entry=git(repo,"ls-tree","-z",commit,"--",full)
        if not entry:
            rows[p]="missing_in_git"
            continue
        meta,name=entry.rstrip(b"\0").split(b"\t",1)
        mode,kind,oid=meta.split()
        if name.decode()!=full or mode not in (b"100644",b"100755") or kind!=b"blob":
            rows[p]="nonregular_git_entry"
            continue
        raw=git(repo,"cat-file","blob",oid.decode())
        rows[p]="exact" if hashlib.sha256(raw).hexdigest()==h else "different"
    # Git-only entries are not proof of absence on production.
    tracked=git(repo,"ls-tree","-r","--name-only","-z",commit,"--","wp-content/themes/upsellio/","wp-content/plugins/upsellio-seo-tools/","wp-content/plugins/upsellio-v3-production/").decode().split("\0")
    unknown=[]
    for p in filter(None,tracked):
        key=p.removeprefix("wp-content/themes/upsellio/") if p.startswith("wp-content/themes/upsellio/") else p.removeprefix("wp-content/")
        if key not in inventory: unknown.append(key)
    return {"commit":commit,"reported_paths":len(rows),"results":rows,"unreported_git_paths":unknown,"complete_filesystem_parity_proven":False}

def references(root, target):
    """Conservative literal-reference hints, not proof of unused code."""
    target=PurePosixPath(target)
    if target.is_absolute() or ".." in target.parts: raise ValueError("Invalid target")
    hits=[]; skipped=[]
    for p in sorted(root.rglob("*")):
        if p.is_symlink(): skipped.append(str(p.relative_to(root))); continue
        if not p.is_file() or p.suffix.lower() not in {".php",".js",".css",".html",".json"}: continue
        rel=p.relative_to(root).as_posix()
        if rel==target.as_posix(): continue
        if p.stat().st_size>8*1024*1024: skipped.append(rel); continue
        raw=p.read_text(encoding="utf-8",errors="replace")
        for i,line in enumerate(raw.splitlines(),1):
            if target.name in line: hits.append({"path":rel,"line":i})
    return {"target":str(target),"literal_hits":hits,"skipped":skipped,"safe_to_delete":False,"limitations":"Dynamic includes, hooks, database template assignments and external callers require separate review."}

if __name__=="__main__":
    p=argparse.ArgumentParser(description=__doc__)
    sub=p.add_subparsers(dest="command",required=True)
    a=sub.add_parser("reconcile");a.add_argument("repo",type=Path);a.add_argument("commit");a.add_argument("inventory",type=Path)
    b=sub.add_parser("references");b.add_argument("root",type=Path);b.add_argument("target")
    x=p.parse_args()
    print(json.dumps(reconcile(x.repo,x.commit,json.loads(x.inventory.read_text())) if x.command=="reconcile" else references(x.root,x.target),indent=2))
