# YEEDI FINTRUST AI / INDIA

> **One Platform. Global Financial Trust.**

YEEDI FINTRUST helps lenders check bank statements before they rely on them. It reads a statement, checks its figures, looks for signs of editing and shows its evidence. **With the standard settings, a person decides every case.** It never says that a document is genuine or that a customer committed fraud.

By YEEDI PAYMENT SOLUTION LIMITED.

**Status on 23 December 2026: working first version, ready for demos with invented statements. Not ready for real loan decisions,** because its accuracy on real statements has not been measured. See [Where we stopped](#where-we-stopped).

Contents: [What it does](#what-it-does) · [Changes so far](#changes-so-far) · [Test results](#test-results) · [Where we stopped](#where-we-stopped) · [Start it](#start-it-on-windows-with-xampp)

Plain PHP 8.1+ and MySQL 8 or MariaDB 10.4+. No framework, no Composer packages.

## What it does

- Reads PDF, CSV, Excel, scans and photos, and checks every balance and total.
- Looks for signs of editing in a PDF: hidden or covered text, changed fonts, pictures over figures, changes after signing.
- Points to payments worth a question, and works out monthly income, salary, EMI and balance figures.
- Sends each case to a second person by default, and nobody can decide a case they uploaded.
- Makes a sealed report with a check code, and keeps an audit log that shows later changes.
- Keeps each organisation's data apart, encrypts stored files, and requires two-step sign-in.
- Offers an API for core banking systems.

## Changes so far

| Step | What changed |
|---|---|
| First version | Website, sign-in, uploads, checks, reviews, reports, API and admin pages |
| Security | Two-step sign-in for everyone, limits on password guessing, 10-hour sessions, database changes with undo, version control |
| Accuracy tool | Measures each field on its own against figures that a person checked |
| Payment patterns | Negative balance, cash, round trips, sudden credits, salary changes, returned payments, unusual descriptions |
| Monthly figures | Income, salary, EMI and balances, each with its method, also in the sealed report and the API |
| Server guide | Setup files, backup, restore and data check. Tried on test systems on one PC, which found 4 faults that were fixed |
| Phase 1 test | Invented statements in the style of HDFC, SBI and ICICI, in 7 formats. It found 11 defects |
| Phase 1, block A | Summary amounts matched to their headings, dates printed over two lines, mostly unread files refused |
| Phase 1, block B | The printed period is checked, and one statement used for two customers is found |
| Phase 1, block C | Clean descriptions, likely salary and likely EMI marked as a guess, small reading faults |
| Phase 1, block D | Clear advice when a photo is too poor to read. Photos are not read any better than before |
| Malware scan | ClamAV checks every upload before any other program opens it. Needs ClamAV on the server; on a development PC without it, the case says "not checked" |
| Descriptions | Transaction descriptions are encrypted in the database and removed after `description_days`, 90 by default. Dates, amounts and balances stay |
| Number check | Tests the format of a PAN, GSTIN or IFSC. It does not show that a number exists, and does not save it |
| Income report | Compares a declared salary with the statement, and now also shows regular credits it did not count |

Every step is in the Git history. The details are in [PHASE1-REPORT.md](PHASE1-REPORT.md).

## Test results

**Invented files only. These numbers say nothing about real statements.**

| Check | Result |
|---|---|
| Automatic tests | 335 passed on SQLite, 339 on MariaDB, 0 failed. A real ClamAV was not on this PC, so its 3 tests did not run |
| Unaltered files that pass every check | 14 of 26 |
| Altered files caught by signs in the file itself, bank set | 18 of 29 |
| Altered PDFs caught, older set | 26 of 27 |
| False alarms, bank set | 0 of 21 |
| Phone photos refused as unreadable | 5 of 6 |

A statement that was rebuilt completely, so that everything adds up, cannot be caught from the file alone. That needs confirmation from the bank.

## Where we stopped

All approved fixes from Phase 1 are built. Work stopped at the **test with real statements**, because there are none yet.

**Next step:** put at least one real statement, with the owner's written consent, in `validation/files/` and follow [validation/README.md](validation/README.md). Git ignores that folder. Never commit a real statement.

After that:

1. Fix what the real layouts show, then collect 30 unaltered and 30 altered statements for each bank and measure the accuracy.
2. Set up a real server in India with [SERVER.md](SERVER.md).
3. Confirm with a lawyer that 90 days is right for descriptions.
4. Get an independent security test and a legal review.
5. Run a pilot with one lender.

The full list is in [PILOT-AUDIT.md](PILOT-AUDIT.md).

## Start it on Windows with XAMPP

1. Start **MySQL** in the XAMPP control panel.
2. For PDF statements, install Poppler for Windows and note the folder that holds `pdftotext.exe`. CSV and Excel (.xlsx, or .xls that is really text) work without it.
3. Open a terminal in this folder and run:

```
C:\xampp\php\php.exe bin\install.php
C:\xampp\php\php.exe -S localhost:8000 -t public public/index.php
```

4. Open http://localhost:8000 and sign in with the administrator you created. Everyone must set up two-step sign-in with an authenticator app at their first sign-in.
5. Under **Users**, add a second person as Reviewer. Nobody can decide a case they uploaded.
6. Upload `samples/altered.pdf`. It should fail at transaction 9. All samples are invented. Payment patterns such as cash, round trips and salary changes are explained in [FRAUD-RULES.md](FRAUD-RULES.md), and the monthly figures in [FINANCIAL-FIGURES.md](FINANCIAL-FIGURES.md). Every case goes to a reviewer, even when nothing is wrong. Setting `review_all` to `false` in `config.php` lets a clean PDF complete by itself; CSV, Excel and scanned files never do.

## Commands

| Command | What it does |
|---|---|
| `php tests/run.php` | Runs the tests on a throwaway database |
| `php tests/audit.php` | Checks 2 invented originals, 27 altered copies and 7 broken files |
| `php tests/validate.php` | Measures accuracy on the real statements you list; see [validation/README.md](validation/README.md). Add `--demo` for invented files |
| `php tests/load.php` | Measures how many uploads this machine handles, in about 22 minutes; see [LOAD-REPORT.md](LOAD-REPORT.md) |
| `php bin/erase-case.php REFERENCE` | Erases one case or account check for good, after asking |
| `php bin/add-organisation.php` | Adds another customer organisation. With `--operator`: YEEDI's own, whose administrators manage countries, providers and prices |
| `php bin/import-banks.php IN ifsc FILE.csv "Reserve Bank of India" DATE` | Replaces India's bank list with a newer one from a CSV file |
| `php bin/account-worker.php` | Sends waiting account checks to the provider and fetches results. Does nothing while `provider_mode` is empty |
| `php bin/demo-requests.php` | Lists website enquiries |
| `php bin/reset-two-step.php EMAIL` | Turns off two-step sign-in for a locked-out administrator |
| `php bin/migrate.php status` | Shows database changes; `up` runs them, `down` undoes the newest. See [database/migrations](database/migrations/README.md) |
| `php bin/check-data.php` | Proves that every document opens, and that no report or audit entry was changed |
| `php bin/check-scanner.php` | Proves that the malware scanner answers and finds a harmless test text |
| `php bin/purge.php` | Deletes documents past `retention_days` and descriptions past `description_days`; schedule it daily. Also removes numbers and names of account checks past `retention_days` |
| `php bin/encrypt-descriptions.php` | Encrypts descriptions saved before migration 001. It can be stopped and started again |

On Windows the tests use the Poppler in `tools/poppler`; set `POPPLER_DIR` to use another one. To run `tests/run.php` on MySQL, create an empty database and set `FINTRUST_TEST_DSN`, `FINTRUST_TEST_USER` and `FINTRUST_TEST_PASS`.

## Report files

A report can be downloaded as a PDF or JSON file. Its report ID and check code can be entered under **Check a report** on the website. The PDF cannot show Indian scripts; it marks each place, and the **Print** button shows them.

## Scans and photos

Scanned PDF, JPG and PNG files need [Tesseract](https://tesseract-ocr.github.io/tessdoc/Installation.html) with its English language file. Set its folder as `tesseract_dir` in `config.php`. Without it these files are refused.

Every scan goes to a reviewer, and no figure is corrected. It was tested with Tesseract 5.5.6 on pictures made from the invented samples, not on real paper scans or phone photos. A picture with more than 1 line in 10 unread is refused, with advice on how to send a better one. Without Tesseract, `tests/run.php` prints `NOT RUN` for the real-scan tests; set `TESSERACT_DIR` if it is in another folder.

## Connect the core banking system

Copy `integrations/FinTrustClient.php` into it and create a key under **API keys**. The website has the API guide at `/developers`.

## Before real customers use it

- Test each bank's layout with statements you are allowed to use. Bank names are recognised, but only the Federal Bank layout has been compared with a real statement (one file).
- Follow [SERVER.md](SERVER.md) to set up a server. It covers these points:
- Serve only the `public` folder, over HTTPS, with a MySQL user that may only read and change rows of this database.
- Behind a load balancer, list its addresses in `trusted_proxies`. Otherwise all visitors share one address and can lock each other out.
- Back up the database, `storage/`, and `app_key` from `config.php`. Without the key, stored documents and descriptions cannot be opened and two-step sign-in stops working.
- Get a legal review and an independent security test.

See [CHECKLIST.md](CHECKLIST.md) for the work left before a pilot, [AUDIT.md](AUDIT.md) for test evidence and blockers, and [WORKFLOWS.md](WORKFLOWS.md) for the status of every planned workflow.

## Not built

Real old Excel files (.xls; only text files with that name are read), a trusted issuer list and revocation checks for digital signatures, webhooks, billing, any outside data source (PAN, Aadhaar, GST, bank, bureau, Account Aggregator), and all countries other than India. The PDF password is passed to Poppler on the command line, so other accounts on the same server could see it for a moment.

Transaction descriptions are encrypted in the database, like the uploaded files. Dates, amounts, balances, customer references and review notes are not. Reports sealed before 24 December 2026 can hold short quotes of page text; they are never changed, so that their check codes keep working.
