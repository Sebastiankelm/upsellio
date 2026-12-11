#!/usr/bin/env python3
"""Read-only inventory of legacy candidates. Static references are not proof of runtime usage."""
import argparse
from collections import Counter, defaultdict
from pathlib import Path
import re
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[1]
THEME = "wp-content/themes/upsellio/"
PHP_FUNCTION = re.compile(r"\bfunction\s+&?\s*((?:upsellio_|ups_|crm_)[a-zA-Z0-9_]+)\s*\(", re.I)
SYMBOL = re.compile(r"\b(?:upsellio_|ups_|crm_)[a-zA-Z0-9_]+\b", re.I)
EXTS = {".php", ".js", ".css", ".json", ".md", ".py", ".yml", ".yaml", ".cjs", ".sh", ".html"}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--details", action="store_true", help="Print all review candidates")
    parser.add_argument("--check-manual-cli", action="store_true", help="Require root CLI guards and reject unguarded diagnostic scripts")
    args = parser.parse_args()
    paths = subprocess.check_output(["git", "-C", str(ROOT), "ls-files", "-z"]).decode("utf-8").split("\0")
    sources = {}
    for rel in filter(None, paths):
        p = ROOT / rel
        if p.suffix.lower() in EXTS and p.is_file():
            sources[rel] = p.read_text(encoding="utf-8", errors="replace")
    runtime = {p:s for p,s in sources.items() if p.startswith("wp-content/") and "/tools/" not in p and "/vendor/" not in p}
    counts = Counter()
    definitions = defaultdict(list)
    for p,s in runtime.items():
        counts.update(x.lower() for x in SYMBOL.findall(s))
        if p.endswith(".php"):
            for name in PHP_FUNCTION.findall(s):
                definitions[name.lower()].append(p)
    candidates = [(name, loc[0]) for name,loc in sorted(definitions.items()) if len(loc)==1 and counts[name]==1]
    duplicates = [(name, sorted(loc)) for name,loc in sorted(definitions.items()) if len(loc)>1]
    components = []
    for p in sorted(runtime):
        if not p.startswith(THEME):
            continue
        rel = p[len(THEME):]
        if not rel.startswith(("inc/", "assets/", "template-parts/")):
            continue
        if Path(rel).suffix not in {".php", ".js", ".css"}:
            continue
        stem = Path(rel).stem
        # WordPress can load templates or assets dynamically; basename matches
        # are intentionally permissive. No literal match means manual review.
        needle = (Path(rel).name.lower(), str(Path(rel).with_suffix("")).lower(), stem.lower())
        if not any(any(n in s.lower() for n in needle) for other,s in runtime.items() if other != p):
            components.append(rel)
    tools = [(p,s) for p,s in sources.items() if p.endswith(".php") and (p.startswith("tools/") or p.startswith(THEME+"tools/")) and not p.startswith("tools/deploy/")]
    guards = Counter()
    unguarded = []
    for p,s in sorted(tools):
        start = s[:1800]
        if re.search(r"PHP_SAPI|defined\s*\(\s*['\"]WP_CLI", start):
            guards["explicit_cli"] += 1
        elif re.search(r"defined\s*\(\s*['\"]ABSPATH", start) and not re.search(r"\b(?:require|include)(?:_once)?\s*[^;]*wp-load", start):
            guards["wordpress_bootstrap"] += 1
        else:
            guards["review"] += 1
            unguarded.append(p)
    print("LEGACY INVENTORY: runtime files=%d, named functions=%d, tools=%d" % (len(runtime),len(definitions),len(tools)))
    print("REVIEW COUNTS: single-reference functions=%d, repeated definitions=%d, components without literal reference=%d" % (len(candidates),len(duplicates),len(components)))
    print("TOOL GUARDS:", dict(sorted(guards.items())))
    if args.details:
        for name,p in candidates:
            print("FUNCTION REVIEW", p, name)
        for name,loc in duplicates:
            print("DEFINITION REVIEW", name, " | ".join(loc))
        for p in components:
            print("COMPONENT REVIEW", p)
        for p in unguarded:
            print("TOOL GUARD REVIEW", p)
    print("Static candidates are not confirmed unused: inspect hooks, external plugins, routes, DB configuration and live usage before retirement.")
    if args.check_manual_cli:
        root_tests = [p for p,s in tools if p.startswith("tools/test-")]
        missing = [p for p in root_tests if not re.search(r"PHP_SAPI\s*!==\s*['\"]cli['\"]", sources[p][:400])]
        if missing:
            print("MISSING ROOT CLI GUARDS", ", ".join(missing), file=sys.stderr)
            return 1
        if unguarded:
            print("UNREVIEWED TOOL GUARDS", ", ".join(unguarded), file=sys.stderr)
            return 1
    return 0

if __name__ == "__main__":
    sys.exit(main())
