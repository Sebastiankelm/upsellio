# Maintenance policy

## Source of truth and release boundary

- `main`: reviewed source code; never assume it exactly matches production.
- `upsellio-deploy`: deployment manifest only; keep it idle once the matching deployment has been acknowledged.
- Feature and fix branches: one scoped change, reviewed PR, then retire the branch after merge and any required production verification.
- Existing historical PRs without a merge require explicit reconciliation before closure. Do not merge old redesign or CRM branches wholesale.
- The active WordPress v3 production plugin and installed companion plugins are separate runtime components. Recover their exact source and verify dependencies before changing or retiring them. A theme-only audit cannot prove these plugins unused.
- Do not use the GitHub production release process to delete server files or uninstall plugins; it is an allowlisted replacement protocol.

## Production inventory

`docs/production-baseline.json` contains a dated inventory of allowlisted theme files provided by the DevOps Bridge. It is not a full server listing. Refresh from the bridge at the start of each release; never copy credentials, customer records or full configuration dumps into Git.

Run `python3 tools/audit-production.py --check-hygiene` to print exact-byte drift and fail on tracked generated artifacts. Use `--strict` only when intentionally checking a matching production snapshot. A mismatch must be resolved from a verified historical revision or an authenticated server copy; do not overwrite newer live code with an older checkout.

## Local worktrees

In an authenticated local clone:
```bash
git fetch --prune origin
git worktree list --porcelain
git worktree prune --dry-run
git branch -vv
```

For each linked worktree, inspect `git status --short`, branch and unpushed commits. Remove a worktree only after verifying no uncommitted or unique work remains, using `git worktree remove PATH` without `--force`. Then use `git worktree prune`. Never delete the active checkout. Delete remote feature branches only after their PR was merged and no newer changes or unresolved production baseline references depend on them.

## Legacy retirement

1. Inventory route, template, WordPress hook, shortcode, REST/AJAX action, cron and CRM dependency usage. A hidden navigation item is not proof of dead code.
2. Recover production v3 source and reconcile theme drift. Keep the currently active renderers, data stores, consent, attribution, SEO and admin permissions working.
3. Isolate old views, duplicated scripts, obsolete one-shot installers and admin utilities. Remove only after reference and runtime checks; preserve rollback revisions.
4. Validate public pages, mobile navigation, lead capture, CRM, existing offers, tracking, indexing and permissions before any destructive cleanup.
5. Keep generated reports as local artifacts or CI artifacts with appropriate access, not in the repository. Never rewrite shared Git history as part of routine cleanup.

## Initial audit, 2026-12-11

The first cleanup removes tracked npm caches, generated browser reports and the expired root blog repair script. Historical commits remain intact. CI guards against reintroducing these artifacts. The production plugin source, full server tree, local worktrees and runtime use of legacy modules have not yet been verified. This is intentionally a non-runtime repository change.

## Legacy inventory and diagnostics

Run `python3 tools/audit-legacy.py --details` to identify single-reference functions, repeated definitions, components without literal references and diagnostic script guards. The output is a review queue, not proof of dead code. CI requires explicit WP-CLI-only guards for the five root OAuth diagnostics. The theme-level utilities still need review against actual production inventory. Do not copy diagnostic tools into the web root during releases.

The 30 exact production files reconciled in PR #37 are recorded in `docs/production-source-recovery.json`. Three newer public CSS/JS files were intentionally preserved; four live sources remain unresolved. No runtime deletion or plugin retirement is authorized by that reconciliation.

Fifteen theme maintenance scripts that lacked an early bootstrap or CLI guard now explicitly reject HTTP before loading WordPress. This is a repository-only hardening change. Their presence and bytes on the server must be verified separately; the existing deployment bridge does not report those paths.

## Branch and worktree inventory (2026-12-12)

After `git fetch --prune origin` in the actual working clone, run:

```bash
python3 tools/audit-worktrees.py --base refs/remotes/origin/main
```

This reports branch ancestry, matching local branch commits, checked-out branches,
dirty, locked, detached and prunable worktrees. It intentionally performs no
deletion. Keep the report local; it can contain filesystem paths.
A branch with zero unique commits is only a retirement candidate: check open PRs,
pinned release references, deployed revisions, rollback requirements and local
worktrees before deleting it. A squash-merged branch can still appear divergent.
Never use a forced removal or force-push as a routine cleanup step.

Remote comparison at main `9b84ddc832a3317b3b15bdd7ffe7925e8643b9cb`:
40 non-main refs, including the protected deployment branch; 9 refs had no
unique commits and 31 were divergent. The deployment manifest was idle.

Ancestry-only retirement candidates (not deleted):

- feature/mobile-callback-20261125
- feature/production-cicd-20261125
- fix/gsc-faceted-blog-20261203
- fix/www-blog-architecture-20261203
- fix/www-service-bridge-compatible-20261203
- release/redesign-all-views-20261125
- release/redesign-fidelity-20261125
- release/redesign-mobile-and-content-20261125
- release/redesign-presentation-20261125

Keep `main` and `upsellio-deploy`. Reconcile the four historical open PRs
individually; do not merge obsolete redesigns wholesale. This branch inventory
does not authorize removing live templates, plugins or backup copies.
