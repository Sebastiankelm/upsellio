# Upsellio

WordPress website for [upsellio.pl](https://upsellio.pl/). Production also uses the v3 presentation plugin and the mobile contact plugin. The theme alone is not a complete restore.

## Website enquiries

- The theme loads inc/website-enquiries.php for the private attribution journal, ad reports and short forms.
- inc/crm.php retains the existing lead post type, the form contract, notifications and historical records. New submissions never merge by email. The reports group by email or phone.
- inc/website-guard.php works alongside the temporary compatibility plugin (Website Enquiries 1.1.0). Both use the same bootstrap flag. Remove the standalone plugin only after confirming that the theme provides the guard on production.
- The legacy CRM app, boutique landing and admin hub are retired. Do not restore their bootstrap hooks. Historical data is not deleted.
- A status edit cannot send a purchase. The payment integration must invoke upsellio_payment_confirmed with the lead ID and supply current consent, an immutable reference and a positive paid PLN amount in grosze via upsellio_verified_payment. Without confirmation, purchases are suppressed. Reconcile any pending or review flags before retrying.

## Regression tests

Run php -n tests/enquiry-regression.php, php -n tests/mobile-callback-contract.php and php -n tests/web-lead-center-contract.php. Use an isolated copy for end-to-end testing and disable outgoing mail and external conversion requests.

## Production deployment


The production default is the authenticated WordPress DevOps Bridge. GitHub CI validates changes; passing CI or merging a PR does not by itself deploy the site. See [production CI/CD](docs/production-cicd.md).

Before publishing a manifest, compare the live allowlisted SHA-256 inventory with the exact source revision. Stop on unexplained drift. Legacy SSH is a manual fallback only.

## Repository hygiene

Keep generated browser reports, dependency caches and local worktrees outside the tracked source tree. Run:

```bash
python3 tools/audit-production.py --check-hygiene
```

The checked-in [production baseline](docs/production-baseline.json) is a dated audit snapshot, not a live health check or deployment authorization. See [maintenance and worktree policy](docs/maintenance.md) for drift reconciliation and legacy-component retirement.

---

