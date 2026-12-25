# Change log

Newest first. Every step is also in Git. "Tested" means invented data, unless it says otherwise.

## Not released

| Date | Change | Tables | Tests |
|---|---|---|---|
| 25 December 2026 | Validation plan, change log and execution status. No program code | None | Not needed |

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

Saved in `backups/20261225-v0.9.0/`: `fintrust_india.sql` and `code.bundle` (the whole Git history). Git ignores this folder.

**Not in this backup:** the uploaded files in `storage/` and the key in `config.php`. The documents were opened from the live `storage/` folder, so a full restore on **another** PC is not proven. The backup is on the same disk as the project.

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
