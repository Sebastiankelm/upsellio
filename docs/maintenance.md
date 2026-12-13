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

## Canonical templates and production inventory (2026-12-12)

The live DevOps Bridge 2.0.0 reported http_ok, no pending release and no
recovery requirement. All 93 allowlisted hashes match the existing baseline
at revision 64af9b69bc693fe701f3d8ce04c06c99123f307c. This is not a full
filesystem inventory and does not establish parity with main.

The WordPress page inventory returned 24 published pages and one draft
(excluding trash). Among the four legacy selectable template aliases, only
template-blog-v4-alt.php is assigned (blog, page 302). The main-branch alias
requires ups-blog-core.php, which requires home.php; the alias's variant
variable is not read by the main-branch home.php. These are compatibility
wrappers, not evidence of four independently rendered designs.

The initial registry change proposed three canonical choices and hid five
aliases. That conclusion was revised after the production source export;
see Recovered source verification below. Existing assigned aliases remain valid. WordPress's native home.php
routing, physical wrappers and existing page metadata are not changed.
The change is intentionally not a production deployment: functions.php is
not in the current bridge inventory, and live wrapper bytes and plugin
dependencies have not been verified. A fresh public blog smoke test was
not available. Do not remove aliases or migrate page 302 before verifying
live source, rendering, filters, pagination, canonical URLs and rollback.

Jetpack Backup did not return backup facts (unavailable, no_site_found).
This is not evidence that hosting backups do not exist. Do not remove
rollback installers or backup themes without an independent recovery path.
The v3 production and preview plugins are still active; their exact source
has not been recovered. Do not publish production source archives or
configuration exports to the public repository.

## Encrypted production snapshot (2026-12-12)

Codex recorded an encrypted code snapshot on the dedicated
`production-code-backups-encrypted` branch at commit
`9c37ef30834d0d551a511a09aa9ff7a96a41c704`, directory
`backups/20261212T065517Z`. Its manifest describes 14,394 entries,
110,386,416 encrypted bytes and three chunks. This is a manifest claim,
not an independently verified restore. The archive includes sensitive
configuration; never upload decrypted files, keys or source exports to this
public repository. It excludes uploads and does not contain a database backup.
The recovery key is held separately in a private WordPress page; do not copy it
into Git, shell arguments, CI logs or chat. Secure an independent copy of the
key in an appropriate password manager, and a separate protected backup of the
database and uploads before destructive production cleanup.

In an authenticated local clone, after checking out reviewed main:

```bash
git fetch origin production-code-backups-encrypted
git worktree add --detach ../upsellio-backup-ciphertext 9c37ef30834d0d551a511a09aa9ff7a96a41c704
umask 077
python3 tools/audit-encrypted-production.py ../upsellio-backup-ciphertext/backups/20261212T065517Z > ../upsellio-private-audit.json
```

Enter the passphrase at the interactive prompt (not on the command line).
The script verifies the chunk order and hashes, reconstructed ciphertext,
decrypted compressed archive size/hash and member count. It streams plaintext,
does not extract any files, and reports only custom theme/plugin paths and
hashes, differences from the checked-out Git HEAD, and matches against the
dated production baseline. Reports remain private. Compare the baseline again
against live DevOps Bridge before treating any snapshot source as current.
If any validation fails, do not use partial output or overwrite production.
The fixture tests cover valid and tampered archives, wrong passphrases and
unsafe tar paths. Actual production decryption remains an operator task.

The earlier experimental one-shot SSH backup workflow failed and used a
different archive/key derivation profile. It is retired from main to avoid
accidental execution; its historical commit remains available. Do not mix its
format with the Codex snapshot. The dedicated backup branch is preserved and
classified as protected by the read-only worktree inventory (not a GitHub
branch-protection rule). Do not prune or rewrite that branch as part of routine
maintenance. Preserve other recovery material until an independent restore is
verified. Prefer encrypted authenticated backups in a private backup store
rather than the public source repository.

## Recovered source verification (2026-12-12)

The administrator-only source export was received and inspected privately.
All 141 entries (129 plugin files and 12 theme files) matched their manifest
byte lengths, SHA-256 and Git blob identifiers; PHP lint passed for all 97
PHP files. Five exported theme paths also matched the Bridge diagnostic hashes.
This is a selected source export, not a complete filesystem or database backup.

Correction to the earlier canonical-template section: the recovered production
ups-blog-core.php is a distinct implementation, and it consumes the variant
flag set by template-blog-v4-alt.php. The main-branch wrapper is not equivalent
to that production implementation. Keep home.php, ups-blog-core.php and the
alternate blog template independently selectable until full reconciliation
and rendering tests. Only the three confirmed compatibility wrappers are
hidden for new assignments. Existing metadata remains unchanged.

The old v3 Preview plugin was deactivated after source review showed
administrator-only preview behavior, with an independent preview mechanism
in v3 Production. Its files remain installed for reversible recovery.
The temporary Source Recovery plugin was deactivated and removed after
successful archive validation. WordPress reported reachability after both
deactivations. No claim is made that every public or CRM flow was tested.

The recovered source revealed identical assets and repeated release payloads.
Do not delete rollback payloads merely because their bytes match; installers
may depend on their paths and release manifests. Keep the recovered files
private while the GitHub repository is public. Reconcile source in a private
repository after credential review, and retain separate backup material.

## Rank Math module consolidation (2026-12-12)

The private Upsellio SEO Tools 1.0.0 package consolidates the legacy Rank Math
REST Bridge 1.1.0, Draft Audit 0.1.0 and Native Draft Audit 0.2.0 modules.
The module bodies were retained apart from internal namespace/class names and
module header labels; both JavaScript assets are byte-identical. The loader
gives active legacy modules precedence and otherwise loads replacements after
plugins_loaded. This is a staged migration, not a change to the SEO analysis
algorithm or a new score calculation. Definitions SEO Bridge, Rank Math SEO
and Rank Math PRO remain active.

Package SHA-256:
8832cda3bc314d33b2a9630aa7825e63e99cf4c7d98ea2bf0c1668f786840991

Local validation: four PHP syntax checks, two JavaScript syntax checks, archive
integrity, normalized module equivalence and eight simulated legacy activation
combinations covering hook counts and draft REST route registration. Production
installation and activation succeeded; all three predecessor plugins were
deactivated sequentially. WordPress reported reachability after each step.
There are now 12 active plugins, compared with 14 before the migration.
The old packages remain installed for rollback.

Read-only before/after checks: seven Rank Math fields on one editable draft,
one published post in edit context and the homepage were unchanged; the
published post's view context did not expose those fields. Post statuses and
modification timestamps remained unchanged. Bridge status was http_ok and
no recovery was required. No posts, scores or site content were written.

Still required: browser tests of both draft audit screens against the native
Rank Math editor on a real draft, authorized custom REST route tests, and
city custom-post-type metadata tests. The native audit's preexisting manual
score-saving capability relies on a browser-supplied report; do not treat it
as cryptographic proof of analyzer provenance and do not submit fabricated
scores. Avoid score writes during smoke tests. Rollback: deactivate the
consolidated package first, then reactivate the three original plugins.
Do not uninstall the legacy packages until these checks pass. Preserve the
private installation package and recovered source outside this public repo.

## DevOps CRM diagnostics migration (2026-12-12)

Upsellio DevOps Bridge 2.0.1 is installed and active on production. Its
deployment engine, existing options, activation migration and cron logic
remain unchanged from the recovered 2.0.0 source. The added independent
read-only module uses a checksum-pinned manifest of 29 historical CRM paths,
without the old release payload or its file-writing activation hook.

The module exposes upsellio_crm_diagnostics_v2 in the existing authenticated
page-947 edit response and supplies the legacy diagnostics and saved status
keys when the old one-shot installer is inactive. It checks site identity,
the exact REST route, edit context and administrator/theme/post capabilities.
Local tests covered all 29 file records, exact/CRLF/mismatch classifications,
permission gates, coexistence, missing/oversize files and symlink rejection.

Production preflight confirmed the deployment manifest was idle. The plugin
was updated in place; old and new diagnostics were then compared in the same
REST response and matched all 29 file records exactly. The CRM Fixed Release
Installer 0.1.3 was deactivated, not uninstalled. Subsequent readback
confirmed both legacy keys still work, 29/29 diagnostics, no diagnostic keys
in view context, all 93 theme checksums matching the historical production
baseline, and unchanged automatic CRM, offer and SEO settings. WordPress
reported reachability and 11 active plugins. The Bridge reported http_ok
and no recovery requirement; no theme files were deployed.

27 CRM files match the old release; inc/crm-app/core.php and
inc/crm-app/render.php differ from that historical release. This is not a
reason to restore older code. The release companion, Offer Release and SEO
Fixed Release remain active pending rollback/dependency review.

Private package SHA-256:
- DevOps Bridge 2.0.1 ZIP: 5c68021cb32779cee28b6fa89ca9aa351e0248485b61413d1698b8be1fd82d3b
- Recovered DevOps Bridge 2.0.0 ZIP: 62529b721519570fdcb2f25ed766c735dc964e5a8c287c27bbac2027236af3db

Keep both private packages; no recovered plugin source was published to
this public repository. If the new module requires rollback, restore the
private 2.0.0 ZIP in place after confirming no pending deployment or recovery,
then verify options, scheduling and status. That rollback loses the migrated
diagnostic module. Do not reactivate the old one-shot installer solely to
restore diagnostics: activation runs its fixed-release write procedure.
A fresh full browser CRM/offer test and an actual controlled deployment test
are still outstanding. Do not claim they passed based on REST or HTTP status.

## Retirement of manual CRM and offer installers (2026-12-12)

The recovered CRM Release 0.1.2 companion registers only an administrative
menu and an authenticated admin-post handler. Offer Release 2.0.6 registers
administrative operations and a non-network activation guard, not a public
rendering hook or automatic theme deployment. No cross-plugin runtime
reference was found in the selected recovered sources; the earlier one-shot
CRM installer (already inactive) contains a reference to the CRM release
lock. This was a limited source inventory, not proof about every server file.

The archived CRM package passed its pinned package hash and 29/29 payload
hash/length checks. Offer Release passed all 21 payload hash checks.
All PHP files included in the two repackaged private ZIPs passed PHP lint.
Comparison with the live Bridge checksums: CRM companion 26/29 exact release
matches; inc/crm-app/actions.php, inc/crm-app/core.php and
inc/crm-app/render.php differ. Offer Release 7/7 match its new variant.
Never use the historical CRM companion to restore a mixed or newer release.

Both plugins were deactivated sequentially, not uninstalled. WordPress
reported reachability after each deactivation. Post-check: 9 active and
8 inactive plugins; Bridge 2.0.1 http_ok, all 93 reported theme hashes
unchanged from the baseline, 29 CRM diagnostic records still available,
offer compatibility ready, automation settings preserved, manifest idle
and no Bridge recovery requirement. No theme files, commercial terms or
customer records were modified. Full browser regression and real deployment
and rollback tests remain outstanding.

Private recovery packages (repacked from selected recovered source):
- CRM Release 0.1.2 ZIP SHA-256:
  3ab42ec9fa58d77339bffa5e86c0427b798a02aa1400d640b1181b2c9e3bb006
- Offer Release 2.0.6 ZIP SHA-256:
  3d1f0f789ce82033b3cc4b23105b74ea7465340b289389775887bfc599c9153d

Keep the original installed directories, private recovery packages and
historical recovery vaults. To access legacy administrative screens, an
administrator can reactivate the corresponding plugin after verifying that
no deployment or recovery is running. Activation alone does not deploy
these two packages. Before any actual restore, verify current source hashes,
backup journal, compatibility, database backup, locks and maintenance
window. Never run two release mechanisms concurrently. Neither package
constitutes a complete backup; the private CRM recovery vault and ability
to restore it were not independently verified. Do not activate the CRM
one-shot installer or SEO Fixed Release merely to inspect them: their
activation hooks can write theme files. SEO Fixed Release remains active
pending migration of its diagnostics and backup-dependent rollback.
Definitions SEO Bridge remains active pending template, migration and REST
regression review. The GitHub repository is still public, so private source
and recovery packages were not committed.

## Definitions SEO consolidation (2026-12-12)

Upsellio SEO Tools 1.1.0 is installed and active on production. Its previous
three Rank Math module directories are byte-identical to 1.0.0. The fourth
module is recovered Definitions SEO Bridge 1.0.2. Its two templates,
calculator PHP, CSS and JavaScript are byte-identical to the recovered files.
The loader gives the active predecessor priority, preserving existing global
upsdef functions. The module does not register the historical automatic
activation migration. The existing nonce-protected explicit administrator
migration remains available. Separate probe cache keys and verification query
values force fresh diagnostic requests after migration.

Local validation: 9 PHP lint checks, 3 JavaScript syntax checks, 16 legacy
activation combinations with actual recovered modules and mocked WordPress
functions, metadata permission callback, public view filtering, template
dispatch and DefinedTerm/DefinedTermSet output, 20-entry calculator map and
10 JavaScript calculation/validation assertions. No full WordPress browser
environment was used for these tests.

The package was updated in place while the standalone Definitions SEO Bridge
remained active. First deactivation returned a Jetpack timeout; readback
showed both plugins still active. A second attempt succeeded and WordPress
reported reachability. Standalone Definitions SEO Bridge is now inactive,
not uninstalled. There are 8 active and 9 inactive plugins.

Fresh authenticated REST diagnostics confirmed 71/71 complete definition
metadata records, 20 calculators, no unmatched authored definition links,
71 archive cards and 71 DefinedTermSet terms. Three individual definition
URLs (SEO, CPC, Canonical) and the glossary archive returned HTTP 200, one
title, one H1, one description, matching canonical, expected schema and
no reported JSON errors. Individual pages contained the contact form;
only CPC had the expected calculator. Seven metadata values, stored scores,
publication statuses and modification dates of the three sampled definitions
were unchanged. View-context CPC did not expose protected metadata or
diagnostics. Stored score range remained 65–77; no recalculation or score
write was performed. These probes are HTML/REST checks, not browser interaction
or form-submission tests.

Bridge 2.0.1 remained http_ok; 93 theme checksums matched the prior baseline,
29 CRM diagnostic records remained available, all automatic scopes remained
enabled and the deployment manifest was idle.

Private SEO Tools 1.1.0 ZIP SHA-256:
bfafe6924697bd49732cfe0e17880f6ae2158de0823c5412d41dac12814dc2db

Keep the previous private 1.0.0 package and the original standalone plugin.
Do not reactivate the standalone plugin while the consolidated definition
module is loaded: both declare the same global symbols. Rollback requires
restoring SEO Tools 1.0.0 first and reviewing the standalone activation
migration (it can fill empty metadata and update the migration report), then
reactivating the standalone plugin in a controlled maintenance window.
Do not run the migration simply to verify the screen. Keep old directories
until browser tests of glossary filtering, calculators, layout, lead delivery
and native Rank Math editor pass. No private recovered code or package was
committed to the public repository. SEO Fixed Release remains active pending
safe rollback/diagnostic migration.

## DevOps Bridge 2.0.2: manual asset lifecycle and SEO diagnostics (2026-12-12)

The recovered 2.0.1 package was extended privately and installed in place
as 2.0.2. The new schema-2 protocol supports explicit add, replace and delete
operations on CSS/JS in existing theme asset directories. Enumerated backend
paths are excluded. Schema 2 always requires manual approval, protected
branches, immutable reviewed commit ancestry, exact before/after hashes,
safe regular paths, a private vault and persisted recovery journal. Add uses
a no-clobber filesystem link, deletion requires an absent path in the reviewed
commit, and rollback supports both restored deleted assets and removal of
newly created ones. Schema 1 and its automatic scope settings are preserved.
See production-cicd.md for the manifest builder and operating procedure.

Local PHP fixture tests used actual isolated filesystem operations, simulated
GitHub and WordPress functions, and covered schema-1 compatibility, schema-2
validation, manual-only gating, branch protection, permissions, remote path
absence, symlinks, historical SEO lock, add/delete/replace, conflicting edits,
rollback, HTTP health failure, SEO diagnostics and REST permissions.
All three PHP files passed lint. No real production asset changes were
submitted; the new live write and rollback paths still need a scoped smoke test.

The live preflight confirmed an idle queue, Bridge 2.0.1 and no pending
recovery. Updating the plugin succeeded. Live readback reported 2.0.2,
http_ok, schemas [1,2], manual add/replace/delete and automatic asset operations
disabled. All 93 theme checksums matched the existing production baseline;
29 CRM diagnostics remained available; all previously enabled automatic
scopes were preserved. The new diagnostic keys were absent in view context.
The deployment manifest remained idle.

The new SEO diagnostic confirmed a historical backup in the database with
four valid baseline payloads and no existing historical lock. The current
cities-seed.php and definitions-seed.php match the historical release.
technical-seo.php and seo-indexing-fixes.php differ from it. Therefore
rollback_ready=false. The legacy SEO Fixed Release 1.0.0 remains active:
the new module only validates that legacy backup; it does not yet execute
its recovery operation. Do not reactivate or run the historical installer
to inspect the backup or force a rollback over newer files.

Private Bridge 2.0.2 ZIP SHA-256:
bea2f909e571ff48863f15bae5b192aab09f743a585da563b610234e9a986a5f

Preserve the 2.0.1 private package for recovery from a plugin update. Do not
downgrade while a schema-2 journal needs recovery. The private implementation
and backup bytes have not been committed to the public repository. The new
repository-side generator and its tests are independent of private code.

## DevOps Bridge 2.0.3 (2026-12-13)

Privately recovered Bridge 2.0.2 was extended and upgraded in place.
Schema 3 is a manual replacement-only protocol for seven extra theme
paths, thirteen SEO Tools files and fifty v3 Production files. All 70
paths were present in the authenticated production inventory. The original
93 checksums matched the earlier baseline. Private source bytes were not
committed. Schema 3 requires a private repository, protected branches,
one component per request, exact hashes, PHP lint for PHP files, admin
approval with independent hosting recovery confirmation, and additional
plugin update permission for plugin paths. Self-update, arbitrary paths,
additions, deletions and plugin activation are excluded.

The local PHP fixture used actual isolated files and mocked GitHub and
WordPress calls. It exercised schema 1/2/3 replacement and restore,
public-repository rejection, manual-only gating, plugin permissions,
PHP syntax rejection, health-failure rollback, mixed component rejection,
unsafe/self-update paths, and code inventory. All three PHP source files
passed lint and the ZIP passed integrity checks. No schema-3 production
writes or host-level recovery tests were performed. The live readback
showed 2.0.3 http_ok, all previous automatic scopes preserved, no recovery
flag, 29 CRM diagnostic records, eight active plugins, idle manifest and
no diagnostic keys in the sampled REST view response.

SEO backup validation now requires all four expected entries. Production
reports valid backup but rollback_ready=false. The legacy SEO Fixed
Release remains active; no historic file restoration was attempted.

Private Bridge 2.0.3 ZIP SHA-256:
c3d3b89d5e45b61579de56e9d84f06d4c7e65c9f58cf7d987e7e5575a0b974a4

Keep the private 2.0.2 rollback package. Never downgrade with a pending
schema-3 recovery journal. Repository remains public, blocking schema 3
execution; do not bypass the private-repository requirement. See the
updated production-cicd.md and read-only code manifest generator.
