# Upsellio chat integration
Production: https://upsellio.pl. Upsellio DevOps Bridge 2.0.4 is installed and active (verified 2026-12-12), alongside the existing Rank Math bridge.
## Setup
Open https://upsellio.pl/wp-admin/tools.php?page=upsellio-devops-bridge as administrator. Preserve the existing private 0700 backup directory. Global automatic deployment is opt-in. CRM, offer and SEO automation require separate opt-ins. Enable every applicable live scope for shared files; both CRM and offer opt-ins are required for shared CRM/offer paths. Automatic backend deployment additionally requires GitHub branch protection on both main and upsellio-deploy. Verify trusted repository writers, required review/checks and branch restrictions before enabling. The upgrade does not turn on backend automation by itself.
## Deployment protocol (schema 1)
This branch carries requests only. Edit source on a feature branch, test and review, then merge approved changes into main. Read live state and exact production file SHA-256 values using page 947 in edit context (meta.upsellio_devops_status). This also reports backend_allowlist, auto, auto_crm, auto_offers, auto_seo, file_mod_allowed, php_lint_available, offer_compatibility_ready, pending recovery and last request. Use a reviewed immutable commit on main and a unique 12-80 character request ID. The manifest must contain EXACTLY four keys: schema (integer 1), request_id, commit (full 40 lowercase hex SHA), files. Each file entry must contain EXACTLY path, before, after (64 lowercase hex SHA-256 strings). Do not include action in deployment manifests, or before_sha256 / after_sha256 keys. Idle is exactly {"schema":1,"action":"idle"}.
Paths are relative to wp-content/themes/upsellio. Use exact production byte hashes, including line endings. Use the existing conservative protocol limits: presentation-only releases at most 12 files; releases with an allowlisted CRM/offer path at most 40 total files and a 32 KiB manifest. Do not assume broader limits for SEO until the exact v2 source is recovered. Existing regular writable files only; each file <=1 MiB. Backend paths are explicitly enumerated by the installed plugin; do not infer permissions from a directory prefix. For shared paths all applicable live automatic scopes must be enabled. For SEO paths require auto_seo. No functions.php, arbitrary inc/, vendor, config, plugins, database migrations, new files or deletions. Do not include client records, credentials or unpublished offer data in this public repository.
The bridge verifies ancestry, checks current and proposed hashes, stages backups, lints PHP, uses a short maintenance window for backend swaps, verifies installed hashes, clears caches and checks homepage HTTP. Offer releases additionally require an existing offer compatibility list (upsellio_offer_legacy_payload_ids_v2); the bridge never creates or edits offer terms. No database rollback is provided. Existing companion release installers must not be used concurrently. Never override a live hash mismatch; reconcile source and re-test. Do not assume a homepage check proves CRM or offer functionality; run scoped functional and visual checks without modifying live customer data. Check final state and all installed hashes before clearing a successful manifest. Only reset request.json to idle after confirming the exact request and hashes; rollback disables automation. Do not overwrite an unrelated pending manifest.
## Manual fallback
Check GitHub, review the manifest and use Deploy reviewed manifest. This requires administrator capabilities and a nonce. The public GitHub repository is a code source, not a public write endpoint. Do not share secrets or attempt to bypass scope opt-ins.
## Rank Math
Read and write SEO fields using WordPress content-items-get/update with post_type post or page, context edit on reads, and meta containing rank_math_title, rank_math_description, rank_math_focus_keyword, rank_math_facebook_title/description and rank_math_twitter_title/description. Preserve existing unrelated content and metadata. A stored rank_math_seo_score may be available in edit responses, but never write a fabricated score; verify recalculation in Rank Math's native analysis. PHP templates with empty post content require separate rendered-content review. Use https://rankmath.com/kb/score-100-in-tests/ as the editorial checklist.

## Source recovery boundary
The bridge reports hashes for 93 allowlisted theme files as of 2026-12-12, not full source or plugin files. See docs/production-cicd.md on main for the reviewed source recovery procedure. Never upload private recovery archives to this public repository. Existing v2 plugin source and all server-side limits still require independent verification; this README change does not modify production or the manifest.

Bridge 2.0.1 adds read-only CRM diagnostics under meta.upsellio_crm_diagnostics_v2 in the authenticated edit response for page 947. Legacy diagnostic keys remain available after deactivation of the old one-shot installer. The CRM diagnostic module is unchanged in 2.0.2.

## Manual-only schema 2 (Bridge 2.0.2)
The new protocol is limited to CSS/JS regular files in existing css/, js/, assets/css/ and assets/js/ directories, excluding enumerated backend scope files. It is never executed automatically. Use an explicitly reviewed commit on main, at most 12 operations, 1 MiB per file, and the same 32 KiB manifest cap. Four top-level keys remain schema (integer 2), request_id, commit, files. Each file entry has exactly path, op, before, after: add has null before; delete has null after; replace has distinct 64-hex SHA-256 values. A delete must be absent in the reviewed commit. Both branches must be protected. The administrator must check and approve the manifest in the existing DevOps tools screen. The server verifies exact live state, including absence for additions, and writes a private recovery journal. No PHP additions/deletions, plugin writes or directory creation. Use the read-only generator in tools/deploy/build-asset-manifest.py on main; see docs/production-cicd.md. A missing hash in the capped inventory is not proof of absence. Do not delete referenced assets or downgrade to 2.0.1 while a schema-2 journal requires recovery. Live schema-2 operations remain untested on production.

Read-only meta.upsellio_seo_diagnostics_v2 in the authenticated edit response for page 947 validates the four historical SEO backup entries and reports drift and rollback readiness. No backup bytes are exposed and the module cannot execute the historical SEO rollback.

## Manual-only schema 3 (Bridge 2.0.3)
Existing regular files only: seven extra theme PHP paths and explicit files in
SEO Tools and v3 Production. One component per release, at most eight
replacements, 1 MiB per file, 32 KiB manifest. The same four top-level keys
as schema 2; schema=3, each entry has path, op=replace, before and after
(distinct 64-hex SHA-256 values). Use fresh authenticated
meta.upsellio_devops_status.code_inventory.files_sha256. Plugin paths are
plugins/upsellio-seo-tools/... or plugins/upsellio-v3-production/...;
remote blobs are under wp-content/. The explicit server allowlist is
authoritative. Private repository and protected branches are mandatory.
Administrator approval and independently tested hosting recovery confirmation
are mandatory; plugin paths also require update_plugins permission.
No auto-execution, add/delete, directory creation, arbitrary plugin install,
activation, Bridge self-update or database migration. PHP lint is not a
runtime compatibility test. See docs/production-cicd.md and
tools/deploy/build-code-manifest.py on main. Never publish recovered private
source here while the repository is public. Production schema-3 writes are
untested; do not downgrade with a pending schema-3 journal.

## Release history and package preflight (2.0.4)
Authenticated edit reads of page 947 expose meta.upsellio_devops_history_v1:
up to 50 release events and a point-in-time recovery inspection of the
current pending or last release. No arbitrary historical restore, vault
paths or backup bytes. Previous release timestamp is unknown if unavailable.
Use tools/deploy/audit-plugin-package.py on main for local structural/hash
validation of a reviewed private ZIP before a separate authorized plugin
installation. No installation or self-update protocol is added; schema
1–3 write boundaries are unchanged. See docs/production-cicd.md.
