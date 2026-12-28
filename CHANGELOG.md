# Change log

Newest first. Every step is also in Git. "Tested" means invented data, unless it says otherwise.

## Not released

| Date | Change | Tables | Tests |
|---|---|---|---|
| 28 December 2026 | First calls to Cashfree's own test system, from a separate test site on a PC. Only the note in `src/providers/Cashfree.php` changed | None | Two of Cashfree's published test accounts: the right one gave "account is valid" and the name matched, the wrong one gave "invalid account" and failed. **Not tried:** webhooks, other error answers, bulk, production, any real account |
| 26 December 2026 | `bin/export-site.php` makes the public pages as plain HTML in a zip, for ordinary hosting. No sign-in, form, upload or database is in it, and each page says that the service is not open there yet. The program itself did not change | None | The script stops on a form, a sign-in link or a broken link. All pages opened under Apache on a PC. **Not tried at a hosting company** |
| 26 December 2026 | Ready for the address `yeedifintrust.com`: the server setup also gets a certificate for `www` and forwards it to the main name, and installs PHP's `curl`. The test run on GitHub stopped at `tests/numbers.php` because Linux has no PHP error log path; the test now allows that. No program code changed | None | See the commit. **The server files were not run on a server** |
| 25 December 2026 | Domestic and International in YEEDI's menu and on the customers' check pages. 34 international countries, all switched off at first: 27 of the EU, UK, UAE, Saudi Arabia, US, Canada, Australia, Singapore. Check digits for IBAN and US routing numbers. Usage counts both sides apart. A provider can no longer be switched on for a country it does not cover. New `views/operator_country.php`, `views/_scope.php`, `tests/countries.php`; changes in `src/BankId.php`, `src/Provider.php`, `src/providers/Cashfree.php`, `src/account_routes.php` and the account and operator pages | `009_international`: only rows, in `countries` and `country_rules`. **Not yet applied to `fintrust_india`** | 462 passed on SQLite, 468 on MariaDB, 0 failed. `tests/audit.php`: 0 unexpected results |
| 25 December 2026 | Bank account verification, block 4 for India: pages for new checks, list, one check, bulk upload of up to 500 lines, comparison with a statement, reviewer's decision; YEEDI's pages for providers, keys, prices, production approval by two people, countries and usage. The worker now sends keys only to the provider's own domain, and account reports hold the statement comparison. New `src/account_routes.php`, `views/account_*.php`, `views/operator_*.php`, `views/_accounts.php`, `_consent.php`, `_method.php`; additions in `src/AccountCheck.php`, `src/Provider.php`, `src/providers/Cashfree.php`, `src/routes.php`, `views/layout_app.php`, `review.php`, `show.php`, `_pages.php`, `app.css`, `deploy/grants.sh` | None | 448 passed on SQLite, 454 on MariaDB, 0 failed. `tests/audit.php`: 0 unexpected results |
| 25 December 2026 | Bank account verification, block 3: worker, encrypted provider keys, Cashfree adapter, webhook address, local test provider. **Never tried against Cashfree itself**, and off by default (`provider_mode` is empty). New `src/Provider.php`, `src/providers/Cashfree.php`, `bin/account-worker.php`; additions in `src/AccountCheck.php`, `src/bootstrap.php`, `src/routes.php`, `config.sample.php`, `deploy/grants.sh` | `008_call_timing`: 2 columns in `provider_calls`. Applied to `fintrust_india` on 25 December 2026; no saved data changed | 422 passed on SQLite, 428 on MariaDB, 0 failed. `tests/audit.php`: 0 unexpected results |
| 25 December 2026 | Bank account verification, block 2 for India: IFSC and account number rules, bank list import, name matching. No page, API or provider yet. New `src/BankId.php`, `src/NameMatch.php`, `bin/import-banks.php`; additions in `src/AccountCheck.php`, `src/bootstrap.php`, `deploy/fintrust` | `007_india`: rows only, no table. Applied to `fintrust_india` on 25 December 2026; only `countries`, `country_rules` and the list of changes differ from before. RBI's list is not loaded | 388 passed on SQLite, 394 on MariaDB, 0 failed. `tests/audit.php`: 0 unexpected results |
| 25 December 2026 | Bank account verification, block 1: levels, consent, review, sealed reports and YEEDI's own administrator. No page, API or provider yet. New `src/AccountCheck.php`; small additions in `src/Auth.php`, `src/bootstrap.php`, `bin/add-organisation.php`, `check-data.php`, `purge.php`, `erase-case.php`, `deploy/grants.sh` | `002_operator` to `006_provider_calls`: 1 column, 12 tables. Applied to `fintrust_india` on 25 December 2026: the 12 other data tables have the same checksum as before, `tenants` only got its new column, and `check-data.php` says all is whole | 371 passed on SQLite, 376 on MariaDB, 0 failed. `tests/audit.php`: 0 unexpected results. Backup before it: `backups/20261225-before-accounts`, full recovery tried |
| 25 December 2026 | Plan for bank account verification. No program code | None | Not needed |
| 25 December 2026 | Option `--values` in the test tool `tests/validate.php`: true value beside the value read, in a private file. Website code unchanged | None | 336 passed on SQLite, 340 on MariaDB, 0 failed. `tests/audit.php`: 0 unexpected results |
| 25 December 2026 | Test protocol approved by the owner. No program code | None | Not needed |
| 25 December 2026 | Full backup with documents and key, recovery guide, final test protocol, GitHub audit. No program code | None | Full recovery tried, see [RECOVERY.md](RECOVERY.md) |
| 25 December 2026 | Validation plan, change log and execution status. No program code | None | Not needed |

### GitHub audit, 25 December 2026

Read only. Nothing was pushed. Covered: all 369 files and commits in the public history, text inside its PDF, Excel and ZIP files, and the 3 test logs.

| Looked for | Result |
|---|---|
| The real `app_key` and database password | Not there |
| Private keys, cloud, GitHub, payment and API keys | None found |
| `config.php`, backups, uploads, real or masked statements | Never committed |
| Account numbers, phone numbers, PAN | Only invented ones in tests and samples |
| Owner's email address | **Public**, in all 23 commits |
| Security weaknesses of the owner's PC and known limits of the checks | **Public**, in `AUDIT.md`, `PILOT-AUDIT.md`, `PHASE1-REPORT.md` |
| Fraud rules and their limits | **Public**, in `src/` and `FRAUD-RULES.md`. They show a forger what to avoid |
| Others who may have it | GitHub shows no forks, stars, clones or views. It cannot rule out copies |

**Recommendation: make it private.** Text inside pictures was not read.

## v0.9.0, 25 December 2026: version freeze

Tag `v0.9.0` on commit `b18df75`. **Tested on invented data only. Not for customer data.** The number is below 1.0 because real accuracy, a real server and an outside security test are missing.

| Part | Version |
|---|---|
| PHP | 8.2.12 on this PC; 8.3 on GitHub. Needs 8.1 or newer |
| Database | MariaDB 10.4.32 on this PC; MySQL 8.4 on GitHub |
| Table changes | `001_encrypted_descriptions`, applied to `fintrust_india` |
| Outside programs | Poppler 26.09.0, Tesseract 5.5.6. ClamAV is not on this PC, so uploads here say "malware scan not checked" |

**What works:** [WORKFLOWS.md](WORKFLOWS.md). **What is missing:** [PLATFORM-PLAN.md](PLATFORM-PLAN.md).

Tests on a clean copy taken from the tag:

```text
tests/run.php, SQLite    335 passed, 0 failed   (real ClamAV: NOT RUN on this PC)
tests/run.php, MariaDB   339 passed, 0 failed   (real ClamAV: NOT RUN on this PC)
tests/audit.php          Altered files: 26 caught, 1 missed. Originals: 2 clean, 0 false alarm.
                         Unexpected results: 0
```

The last three commits of this version are not on GitHub yet, so its tests on MySQL 8.4 and real ClamAV have not run for them.

### Backup evidence

| Check | Result |
|---|---|
| Copy of `fintrust_india` | 767,548 bytes, finished without an error |
| SHA-256 | `01011142525ea25a7ac34fa87a4c0326782e50ba58f272877c35e62294647bde` |
| Restored into a new, empty database | No error, under 1 second |
| Rows and checksum of all 14 tables, original against restored | Equal |
| Table definitions | Equal |
| `bin/check-data.php` on the restored copy | 8 documents, 8 reports and the audit log: "All of it is whole" |
| The same check after one audit entry was damaged on purpose | Found: "audit log broken at entry 1" |
| Afterwards | Restored copy removed; the real database checked again, whole |

Saved in `backups/20261225-v0.9.0/`: `fintrust_india.sql`, `code.bundle` (the whole Git history), `storage/` and `SHA256SUMS`. The key is apart, in `backups/20261225-v0.9.0-key/`. Git ignores both folders.

The uploaded files and the key were added later the same day, and a full recovery from the backup alone was tried: [RECOVERY.md](RECOVERY.md). **Still open:** the backup is on the same disk as the project, and a restore on another PC is not proven.

### Going back to this version

1. Stop the website. Make a new backup first.
2. Code: `git switch --detach v0.9.0`
3. Database, only if tables changed: run `bin/migrate.php down` once for each newer change. If data is wrong, restore the SQL file into a **new** database, run `bin/check-data.php` on it, then change `config.php`.
4. Run `tests/run.php` and `bin/check-data.php`.

## Before v0.9.0

| Commit | Change |
|---|---|
| `b18df75` | Platform plan |
| `e170b58` | Number check page: format of PAN, GSTIN and IFSC |
| `49f2c90` | Load test and report |
| `ff3bdec` | Descriptions encrypted, and removed after `description_days` |
| `9d3eaf6` | Malware scan of every upload |
| `36adbf9` | Tests on GitHub at every push |

Older steps: `git log`.
