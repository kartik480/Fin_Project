# YEEDI FINTRUST India: first version

Bank statement verification. Plain PHP 8.1+ and MySQL 8 or MariaDB 10.4+. No framework, no Composer packages.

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
| `php bin/erase-case.php REFERENCE` | Erases one case for good, after asking |
| `php bin/add-organisation.php` | Adds another customer organisation |
| `php bin/demo-requests.php` | Lists website enquiries |
| `php bin/reset-two-step.php EMAIL` | Turns off two-step sign-in for a locked-out administrator |
| `php bin/migrate.php status` | Shows database changes; `up` runs them, `down` undoes the newest. See [database/migrations](database/migrations/README.md) |
| `php bin/check-data.php` | Proves that every document opens, and that no report or audit entry was changed |
| `php bin/purge.php` | Deletes documents past `retention_days`; schedule it daily |

On Windows the tests use the Poppler in `tools/poppler`; set `POPPLER_DIR` to use another one. To run `tests/run.php` on MySQL, create an empty database and set `FINTRUST_TEST_DSN`, `FINTRUST_TEST_USER` and `FINTRUST_TEST_PASS`.

## Report files

A report can be downloaded as a PDF or JSON file. Its report ID and check code can be entered under **Check a report** on the website. The PDF cannot show Indian scripts; it marks each place, and the **Print** button shows them.

## Scans and photos

Scanned PDF, JPG and PNG files need [Tesseract](https://tesseract-ocr.github.io/tessdoc/Installation.html) with its English language file. Set its folder as `tesseract_dir` in `config.php`. Without it these files are refused.

Every scan goes to a reviewer, and no figure is corrected. It was tested with Tesseract 5.5.6 on pictures made from the invented samples, not on paper scans or phone photos. Without Tesseract, `tests/run.php` prints `NOT RUN` for the real-scan tests; set `TESSERACT_DIR` if it is in another folder.

## Connect the core banking system

Copy `integrations/FinTrustClient.php` into it and create a key under **API keys**. The website has the API guide at `/developers`.

## Before real customers use it

- Test each bank's layout with statements you are allowed to use. Bank names are recognised, but only the Federal Bank layout has been compared with a real statement (one file).
- Follow [SERVER.md](SERVER.md) to set up a server. It covers these points:
- Serve only the `public` folder, over HTTPS, with a MySQL user that may only read and change rows of this database.
- Behind a load balancer, list its addresses in `trusted_proxies`. Otherwise all visitors share one address and can lock each other out.
- Back up the database, `storage/`, and `app_key` from `config.php`. Without the key, stored documents cannot be opened and two-step sign-in stops working.
- Get a legal review and an independent security test.

See [CHECKLIST.md](CHECKLIST.md) for the work left before a pilot, [AUDIT.md](AUDIT.md) for test evidence and blockers, and [WORKFLOWS.md](WORKFLOWS.md) for the status of every planned workflow.

## Not built

Old Excel files (.xls), malware scanning, a trusted issuer list and revocation checks for digital signatures, webhooks, billing, any outside data source (PAN, Aadhaar, GST, bank, bureau, Account Aggregator), and all countries other than India. The PDF password is passed to Poppler on the command line, so other accounts on the same server could see it for a moment.

Transaction descriptions are stored readable in MySQL; only the uploaded files are encrypted.
