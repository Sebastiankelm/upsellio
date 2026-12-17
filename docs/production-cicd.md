# Production CI/CD — upsellio.pl

The default production transport is the installed WordPress Upsellio DevOps Bridge 2.0.4. GitHub Actions validates code only; a successful validation is not evidence of a production deployment. No SSH is needed. Do not run the legacy transport concurrently.

## Chat-driven release (schema 1, no SSH)

1. Make a focused PR; wait for required checks and merge the reviewed revision to main.
2. Read WordPress page 947 in edit context with meta. Use only meta.upsellio_devops_status. Require configured, auto, file_mod_allowed, php_lint_available, and no recovery_required. For backend paths require the corresponding auto_crm, auto_offers and auto_seo settings (all applicable scopes for shared paths). Require offer_compatibility_ready for offer paths.
3. Fetch .upsellio-deploy/request.json from branch upsellio-deploy. Do not replace a pending request. The idle document is exactly {"schema":1,"action":"idle"}.
4. Select only reviewed, existing, allowed theme files. Fetch exact bytes from the pinned main commit and the known production baseline from GitHub. Compare production SHA-256 against the baseline byte hash; uniform LF/CRLF differences may be reconciled only by establishing the exact matching byte representation. If production is neither the expected reviewed baseline nor already the candidate, stop and reconcile; never use an unexplained live hash as authorization to overwrite. Skip unchanged files. For scope and size limits see the README on upsellio-deploy. Do not add paths by guessing; use the live files_sha256 and backend_allowlist.
5. Publish the exact schema-1 manifest on the request branch with a unique request_id, commit, and files entries (path, before, after). Use the current blob SHA for optimistic concurrency. WordPress polls and applies the manifest automatically, subject to its own safety checks and schedule.
6. Read the live status again: verify the exact request ID, commit, success state, all resulting hashes, no recovery flag, and functional checks for the affected public, CRM, offer or SEO scope. Do not claim completion until verified. Only then reset the exact consumed manifest to idle. Never alter offer terms or customer data in a deployment smoke test.

WordPress bridge retains file backup, lint, rollback, cache clearing, explicit allowlists and offer compatibility checks. Schema 1 does not cover database migrations, new theme files, deletions, plugin self-update or arbitrary shell commands. Schema 2 adds only the separately reviewed asset operations below. Cron is traffic/schedule dependent; do not promise immediate installation.

## Legacy SSH fallback

Disabled by default, including pushes to main. It runs only on a manual workflow dispatch on main with repository variable UPSELLIO_ENABLE_LEGACY_SSH explicitly true. Use only if an administrator deliberately switches transport and has verified the independent production baseline and stopped concurrent bridge deployments. Never commit SSH credentials; the legacy workflow requires UPSELLIO_SSH_HOST, UPSELLIO_SSH_USER, UPSELLIO_SSH_PRIVATE_KEY, UPSELLIO_SSH_KNOWN_HOSTS and optionally UPSELLIO_SSH_PORT. Keep host-key verification enabled. The old SSH tools are retained for compatibility, not the normal release path.

## Bridge source

The selected Bridge source was recovered and reviewed privately. Versions 2.0.1 and 2.0.2 were installed in controlled stages. Private packages remain outside this public repository; see maintenance.md for verified deployment and recovery constraints.

### Temporary source recovery (administrator only)

The live 2.0.0 bridge reports hashes for 93 allowed theme files, not plugin source
or a complete filesystem inventory. On 2026-12-12 the CRM diagnostic reported
inc/crm-app/render.php at 665736 bytes; its exact Git blob was not found in
GitHub. The single-release CRM diagnostic did not report a persistent backup.
Do not overwrite unexplained hashes or remove rollback installers.

The source-only utility in tools/source-recovery/upsellio-source-recovery/ is
a separate, temporary WordPress plugin. Package that directory as a ZIP; install
and activate only after review, then use Tools > Upsellio Source Recovery.
An administrator must explicitly request a private download using a nonce.
It exports only selected Upsellio plugin source directories and selected theme
files, with a SHA-256/Git blob manifest, exclusions and missing paths. No public
endpoint, remote upload, database export, arbitrary path parameter, deployment,
or changes to existing plugin code. It requires PHP ZipArchive or PharData and
a writable private temporary directory. Limits: 2000 files, 8 MiB each, 64 MiB total.

Treat the resulting archive as confidential. It is not a complete backup;
filename exclusions cannot guarantee absence of embedded secrets. Inspect the
archive privately and compare its manifest to live diagnostic hashes. Never
commit the archive or unreviewed recovered source to the public repository.
Disable and remove the temporary helper once recovery is finished. Do not
replace the live Bridge or v3 plugin until their source and recovery paths have
been verified. Test production rendering, lead capture, CRM permissions, offers
and rollback separately.

### CRM diagnostic compatibility (Bridge 2.0.1)

Authenticated administrator edit reads of page 947 also expose
meta.upsellio_crm_diagnostics_v2. After the one-shot CRM installer is inactive,
the bridge maintains its legacy status and file diagnostic fields. These are
read-only historical-release comparisons, not permission to restore that
release. The scope and write protocol above are unchanged. Never reactivate
the old one-shot installer only to recover a diagnostic: activation can write
files. See maintenance.md for verified migration and private rollback packages.

## Manual asset lifecycle (Bridge 2.0.2, schema 2)

This protocol permits explicit add, replace and delete operations on regular
CSS/JS files in existing css/, js/, assets/css/ and assets/js/ directories.
Enumerated CRM/offer/SEO backend paths are excluded. There is no PHP addition
or deletion, directory creation, arbitrary plugin write, or database migration.
Schema 1 remains the default automatic replacement protocol. Schema 2 is never
automatically executed, even with all automatic scope options enabled.

Use a reviewed commit already on main and a fresh private JSON object from
meta.upsellio_devops_status (page 947, authenticated edit context). Confirm the
deployment queue is idle. Select only independently verified baseline files
and explicitly reviewed operations. An absent key in the limited hash inventory
does not establish that a file is absent. Inspect all enqueue calls, CSS imports,
JavaScript dynamic references and rendered pages before proposing a deletion.

Build a local JSON plan (list of objects with exactly path, op, before).
For add use null before; for replace/delete use the independently reconciled
live SHA-256. Run in an authenticated clone with current origin/main:

```bash
umask 077
python3 tools/deploy/build-asset-manifest.py \
  --commit <reviewed-main-commit> --request-id <unique-request-id> \
  --plan ../private-asset-plan.json --live-status ../private-live-status.json \
  > ../reviewed-asset-manifest.json
```

The builder is read-only and calculates after hashes from the exact committed
Git blob bytes. It refuses unmerged commits, unsafe paths, mismatched live
hashes, additions conflicting with the reported inventory, deletes still present
in the reviewed commit, symlinks, unchanged replacements and files over 1 MiB.
It never publishes a manifest or deploys anything. Server-side preflight is
authoritative and checks exact live absence for add.

The manifest has exactly four top-level keys: schema (2), request_id, commit,
files. Each entry has exactly path, op, before, after. Add requires null before;
delete requires null after; replace requires two distinct lowercase 64-hex
SHA-256 values. At most 12 files, 1 MiB per file, 32 KiB manifest. The server
requires protected main and upsellio-deploy branches for manual schema 2,
verified commit ancestry, writable regular paths without symlinks, a private
backup vault, a persisted recovery journal and the absence of the old SEO
recovery lock. Deletions require the asset to be absent in the reviewed commit.

Publish only an exact reviewed request to upsellio-deploy with its current
blob SHA and explicit operator approval. In Tools > Upsellio DevOps, check
GitHub and review the manifest; the administrator must submit the nonce-bound
approval. After deployment verify the request, installed/absent paths, hashes,
affected pages and no recovery flag, then reset that exact request to idle.
Do not test by deleting a referenced production file. The rollback restores
removed and replaced assets and removes newly added ones, refusing conflicting
intervening edits. Do not downgrade to Bridge 2.0.1 while a schema-2 journal
requires recovery: the older bridge does not understand it.

Local isolated filesystem tests exercised all three operations and rollback,
including simulated HTTP failure and conflicting external edits. Live schema-2
writes/rollback have not yet been exercised. The production plugin update itself
was verified with an idle queue and all 93 prior theme hashes unchanged.

### Historical SEO backup diagnostics (2.0.2)

The administrator-only edit response adds meta.upsellio_seo_diagnostics_v2,
which checks the four historical SEO release paths and validates the stored
database backup against pinned Git blob baselines without exposing file bytes.
It reports backup validity, current release matches, the historical lock and
rollback readiness. Live readback found all four backups valid, two current
files differing from the historical release and rollback_ready=false. Keep
the original SEO Fixed Release plugin and backup until its recovery path is
safely replaced. No old SEO release or database migration was run.

## Manual code replacement (Bridge 2.0.3, schema 3)

Schema 3 supports only existing regular files from an explicit server-side
allowlist: seven additional theme PHP entry points and 63 files belonging to
SEO Tools and v3 Production. One component per release, at most eight
replacements and 1 MiB per file. No add/delete, directory creation, arbitrary
plugin installation, Bridge self-update or database migration. Schema 1 and
2 retain their existing restrictions. Schema 3 is never automatic.

Before publishing any recovered source, make the repository private and
review files for embedded secrets. The server verifies repository privacy,
protected main and request branches, reviewed commit ancestry, permissions,
private backup vault, exact before/after hashes and PHP lint. Plugin writes
also require update_plugins. The administrator must confirm independently
tested hosting recovery in the approval form: a PHP runtime error could
prevent WordPress and Bridge from booting. Syntax lint alone cannot establish
runtime compatibility or prevent database side effects.

Use the fresh authenticated code_inventory.files_sha256 under
meta.upsellio_devops_status, not the original 93-file baseline, for the new
paths. Plan entries must contain path, op (replace), before. Paths are relative
to the theme or start with plugins/upsellio-seo-tools/ or
plugins/upsellio-v3-production/; remote plugin files live under wp-content/.
The inventory is a bounded allowlist, not a complete filesystem scan.

In a trusted authenticated clone with current origin/main:

```bash
umask 077
python3 tools/deploy/build-code-manifest.py \
  --commit <reviewed-main-commit> --request-id <unique-request-id> \
  --plan ../private-code-plan.json --live-status ../private-live-status.json \
  > ../reviewed-code-manifest.json
```

The generator is read-only. It checks commit ancestry, exact candidate Git
blob bytes, independently reviewed live hashes, component boundaries and
PHP lint availability. It does not independently establish remote repository
privacy, branch protection, functional compatibility or a tested hosting
recovery path; the server and operator must check these before execution.
The manifest uses the same four top-level keys and per-file keys as schema 2,
with schema=3 and op=replace; both hashes are required.

Do not publish while the repository is public or another request is pending.
Review and explicitly approve in the administrator tools screen. Verify
request identity, checksums and scoped functionality after execution, and
only then clear the exact consumed request. If the site fails to boot, use
independent hosting recovery. Do not downgrade Bridge while a schema-3
journal requires recovery.

The 2.0.3 plugin upgrade was verified on production with 70/70 additional
paths present, all previous 93 hashes unchanged, 29 CRM diagnostic records,
valid historical SEO backup but rollback_ready=false, and idle queue.
Actual schema-3 production writes and independent hosting recovery have not
been tested. The private repo gate currently prevents their use.

## Release history and private package preflight (Bridge 2.0.4)

The existing Tools > Upsellio DevOps screen displays up to 50 release events.
Authenticated edit reads of page 947 expose meta.upsellio_devops_history_v1:
request ID, commit, schema, file count, result and UTC event timestamp. Only
the previous last release can be displayed from pre-upgrade state; its date
is unknown. Future deployment and rollback outcomes are recorded alongside
the existing journal. No private vault paths or source bytes are exposed.
History is bounded operational metadata, not a tamper-proof audit log or
a complete backup. Recovery still targets the current pending or last release.

The read-only recovery inspection checks the journal, backup location and
hashes, current file hashes, permissions and recovery modes. This is a
point-in-time check, not authorization or proof that a future restore will
boot successfully. A fresh check and independent hosting recovery are required
before actual rollback. No historical rollback or production deployment was
performed to test this upgrade.

For a separately reviewed private package of Bridge, SEO Tools or v3
Production, use the local ZIP inspector:

```bash
umask 077
python3 tools/deploy/audit-plugin-package.py ../private-package.zip \
  --slug upsellio-devops-bridge --version 2.0.4 \
  --sha256 <independently-reviewed-sha256> > ../private-package-report.json
```

The inspector validates the exact archive SHA-256, one expected top-level
directory, main plugin header/version, bounded member lengths and counts,
file types, duplicate/case collisions, paths, CRC reads and per-file hashes.
It does not extract, execute, upload or install anything. This is structural
preflight, not a vulnerability scan or code-signing verification. Manually
review code and secrets, lint in the target PHP version, compare full package
inventory to the installed version, preserve rollback packages and verify
host recovery before installation. Package installation remains a separate
authorized administrator operation. No new server write scopes, arbitrary
plugin installation or self-update protocol have been added. Schema 3
continues to require a private repository; the current repository is public.

Production 2.0.4 was installed from the privately reviewed ZIP
(SHA-256 5790d19ff8dab9c60757a6d5a70d90f2d39d76533cd0f7439a40826b8180f561).
Three PHP lint checks and ten isolated assertions passed. The first
post-install authenticated read failed remotely; the retry confirmed http_ok,
93 baseline hashes unchanged, 70 additional inventory entries, 29 CRM
diagnostic records, valid historical SEO backup but rollback_ready=false,
unchanged automatic scopes, and a two-file last-release backup inspection
with 2/2 checks passed. The sampled public REST response did not contain
protected fields. Eight active plugins and idle manifest remain unchanged.
No private plugin implementation was committed here.
