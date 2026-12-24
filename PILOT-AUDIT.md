# Pilot readiness audit, 23 December 2026

**Verdict: good base, not ready for customer data.** Keep PHP and MySQL. Fix five things first: defects 18 to 22 below. Then measure on real statements.

- No application code, settings or database table was changed for this audit.
- The auditor also wrote much of the code, so this is **not** an independent audit.
- Every test used invented data. Nothing in `storage/` was opened.
- Earlier results are in [AUDIT.md](AUDIT.md) (defects 1 to 17). The wider plan is in [CHECKLIST.md](CHECKLIST.md). This file adds what is new.

Status words: **Done** = works and has tests. **Partly** = some of it works. **Blocked** = needs someone outside the code. **Not started** = no code.

> **Update, 23 December 2026:** tasks 1 to 7 are done, with one exception. In task 6 the app has its own limited login, but the open MySQL port and the empty `root` password were left, because another project (`yeedi_studio`) uses the same server. Tests then: 196 passed, 0 failed.
>
> Task 8 (block 2) is done as well: the accuracy tool now measures bank, last 4 account digits, IFSC, each row's date, amounts, balance and description, and scan confidence. IFSC and confidence are read from the saved findings, so the `ifsc` database column planned below was not needed. Tests then: 201 passed, 0 failed.
>
> Task 11 is built: see `FRAUD-RULES.md`. Its limits are chosen by judgement and its false alarms are not measured, so it is **not complete** until it has run on real files. Tests then: 218 passed, 0 failed.
>
> Task 12 is built: see `FINANCIAL-FIGURES.md`. Several accounts together stay in task 22. The figures are also in the online report, the PDF, and the API as `monthly_figures`. Task 13 is done: reports also print one report ID, the time they were made, and the severity and confidence of each finding. Tests then: 233 passed, 0 failed.
>
> Task 18 is written: see `SERVER.md` and `deploy/`. The trial on a PC passed, with invented data. It is **not complete** until it has run on a real server.
>
> The trial found and fixed four faults: a repeated Nginx setting stopped the setup; the first backup failed on a new server; scans at the same moment slowed each other down (8 scans: 28 seconds, now 4); and **uploads at the same moment could fail with a database deadlock**, which affected every earlier version. Tests now: 237 passed on SQLite, 238 on MySQL 8.4 and MariaDB 10.4, 0 failed. No real statement has been measured yet. The rest of this file shows the state before those fixes.
>
> Task 16, 24 December 2026: every upload is scanned by ClamAV before any other program opens it. It is **not complete** until it has run on a real server.
>
> Task 15, 24 December 2026: descriptions are encrypted and removed after `description_days`. Existing databases need migration 001 and `bin/encrypt-descriptions.php`.

## A. Architecture and technology

| Part | What is there |
|---|---|
| Language | Plain PHP 8.1+ (8.2.12 on this PC). No framework, no Composer packages |
| Database | MySQL 8 or MariaDB 10.4+. Tested on MariaDB 10.4.32; MySQL 8 is untested. 13 tables |
| Outside programs | Poppler 26.09.0 (PDF), Tesseract 5.5.6 (scans). Each is started without a shell and stopped after 60 seconds |
| Entry point | `public/index.php`, then the route list in `src/routes.php` |
| Reading | `Statement.php` (CSV, PDF), `Xlsx.php` (Excel), `Scan.php` (scans, photos) |
| Checking | `Analyzer.php` (sums, types), `Forensics.php` (PDF signs), `Income.php` (salary comparison) |
| Cases and reports | `Verification.php`, `ReportPdf.php` |
| Security | `Auth.php`, `Totp.php`, `Vault.php` (AES-256-GCM files) |
| Work model | Everything runs inside the upload request. There is no queue |
| Tests | `tests/run.php`, `tests/audit.php`, `tests/validate.php` |

Results today:

| Command | Result |
|---|---|
| `tests/run.php`, SQLite | 182 passed, 0 failed |
| `tests/run.php`, empty MariaDB | 182 passed, 0 failed |
| `tests/audit.php` | 26 of 27 altered files caught, 0 false alarms on 2 originals |
| `tests/validate.php --demo` | Runs. Misses its targets because the demo includes the known perfect fake |

## B. Module status: existing against required

### Phase 1. Real statement validation

| Required | Status | Gap |
|---|---|---|
| Test tool, register, evidence report | Done | `tests/validate.php` |
| Results on HDFC, SBI, ICICI | Blocked | Needs consented files. No real file of these banks has been tested |
| Transaction count, opening, closing, totals, adding-up, time, errors | Done | Recorded for each case |
| Date, debit, credit, balance of each row | Partly | Judged together as one row, not as four separate rates |
| Bank name, account number, IFSC, narration, extraction confidence | Not started | The tool does not compare them. IFSC is not saved in its own column |
| Native PDF, Excel, CSV | Partly | Invented files only, plus one real Federal Bank PDF |
| Scanned PDF, PNG | Partly | Clean invented pictures only |
| JPG, phone photos | Partly | JPG is accepted; no JPG upload was read end to end. No phone photo tested |

### Phase 2. Forensics

| Required | Status | Gap |
|---|---|---|
| Metadata, repeat saves, scripts, attachments | Done | |
| Font and overlap checks | Done | Font check needs at least 20 amounts |
| Altered rows | Done | Through balances, totals and comparison with an earlier file |
| Text against what the page shows | Partly | **Defect 18** |
| Duplicate documents | Partly | Exact copy only. A second photo of the same page is not recognised |
| Replaced pages | Partly | Page numbers and page size only |
| Document hash | Done | SHA-256 |
| Original against processed file | Partly | Compares transactions, not pages |
| Picture editing, screenshot and photo analysis | Not started | Reported as "not checked" |
| Integrity, consistency and source kept apart | Done | Separate results. Source is always "not checked" |

### Phase 3. Fraud rules

| Rule | Status |
|---|---|
| Duplicate rows, returned payments, opening and closing mismatch, repeat file, future dates | Done |
| Frequent returns (a count limit) | Partly: any one return is flagged |
| Negative balance | Partly: counted, but raises no finding |
| Salary | Partly: compared with a declared amount only |
| Cash deposits, large transfers, circular payments, sudden balance change, EMI pattern, odd narration, multiple accounts | Not started |

Test: an invented statement with a ₹9,00,000 cash deposit, a balance of −₹49,000 and ₹9,50,000 leaving and returning in a day raised **no fraud finding**.

Every finding already has an ID, description, severity, evidence, page and rule code. Two parts are missing: a recommended action, and a numeric confidence. A number should wait until it is measured on real files; until then "low, medium, high" is the honest form.

### Phase 4. Financial figures

| Figure | Status |
|---|---|
| Monthly credits and debits, average daily balance, lowest and highest balance, totals by type | Done |
| Salary analysis | Partly: not saved, no check code |
| EMI identification | Partly: by words only; no lender, amount or due-date pattern |
| Average monthly balance, average monthly credits and debits, income stability, liabilities, cash flow, business analysis, several accounts together | Not started |
| Written method for each figure | Partly: in code comments, not in a document |

### Phase 5. Security

See section E.

### Phase 7. Reports

| Required | Status |
|---|---|
| Reference, version, check code, bank, account, period, balances, findings, review, limits, SHA-256, check page | Done |
| Unique report ID | Partly: reference plus version is unique, but is not printed as one ID |
| Confidence levels, generation time | Partly: saved, not printed in the PDF |
| Transaction, income, salary and EMI summary | Not started in the sealed report |
| QR code | Not started. The check code does the same job |

The report-check page already says "matches our record" and does not say that a bank confirmed anything.

### Phase 8. Pilot

| Required | Status |
|---|---|
| Organisations, roles, history, audit trail, API keys, API guide, PDF | Done. A new organisation is added from the command line |
| Usage logs | Partly: the audit log has it; there is no usage page. Raw API call records are deleted after a day |
| Webhooks | Not started |
| Feedback and issue tracking | Not started. A shared sheet is enough for one pilot |
| Bank or Account Aggregator connection | Blocked: needs contracts and permission |

## C. Critical defects and risks

Defects 13 to 16 of AUDIT.md are still open. New ones:

| # | Defect | Severity | How it was found |
|---|---|---|---|
| 18 | **A full-page picture can hide different figures.** The page showed a salary of 52,000; the text under the picture said 92,000. The program used 92,000 and reported "completed, no anomalies detected". `Forensics::covered()` skips any picture larger than a quarter of the page, treating it as a background | Critical | Invented file, run through the full check |
| 19 | **A clean-looking PDF completes with no person involved**, although a rebuilt fake (defect 13) passes every check | High | File 06: `completed` |
| 20 | **Password guessing is limited per address only.** 60 wrong guesses at one account from 60 addresses: none blocked | High | Test on a throwaway database |
| 21 | **The app does not know it is behind a proxy or load balancer.** All users would share one address, so 30 failed sign-ins by anyone lock out everyone. The secure cookie flag and HSTS would also be off | High before hosting | Lock-out tested; the rest read in `index.php` and `Auth.php` |
| 22 | **Local database is open.** MySQL listens on every network address, `root` has no password, and another account, `yeedi`, may sign in from any host. Remote sign-in and the Windows firewall were not tested | High if other people share the network | Server settings |
| 23 | No database migration method. Any table change is manual, with no rollback | High | Code |
| 24 | No version control. More than one person or tool edits this folder, so a bad change cannot be traced or undone | High | Folder |
| 25 | Officers and reviewers may work without two-step sign-in. A session has an idle limit (30 minutes) but no total limit | Medium | Code |
| 26 | JPG and PNG cases have no evidence images, so a reviewer must download the file | Medium | Code |
| 27 | A balance break in a scan is labelled "high confidence" although a misread digit can cause it | Medium | Browser test |
| 28 | The audit page rechecks the whole log each time it opens, so it slows as the log grows | Low | Code |

**Risks that are not code faults**

- Accuracy on real statements is unknown. This is the largest risk.
- `layout-masked.txt` and `storage/dev-login.txt` are still in the folder. AUDIT.md asked for their removal.
- `fintrust_india` holds 6 cases. If any came from a real statement, that data is on an unhardened PC.

## D. Real bank validation requirements

**From the owner**

| Need | Detail |
|---|---|
| Consent | A form checked by a lawyer. It must cover testing, altered copies and a deletion date |
| First set | 3 genuine files per bank, in the formats you will accept. For finding layout problems |
| Judging set | 30 genuine and 30 altered per bank that the developer has not seen |
| Scans and photos | The same statements printed, scanned and photographed, listed as separate cases |
| True figures | Read from the statement by a person, never copied from the program |
| Targets | Agreed **before** the run. Proposed ones are at the top of `tests/validate.php` |

**Anonymising:** changing names in a PDF saves the file again, which damages the forensic result. Use the untouched original, with consent, on an encrypted PC for forensic tests. Use anonymised copies only to fix layouts.

**Missing from the tool:** expected bank, account ending and IFSC columns; separate rates for date, debit and credit, balance and narration; scan confidence. Old registers must keep working.

A pass on 30 files still allows a true error rate of about 11%.

## E. Security and compliance gaps

### Security

| Area | State | Gap |
|---|---|---|
| Passwords | Hashed, 12 characters minimum | Defect 20. No check against leaked passwords |
| Two-step sign-in | Works; required for admins | Defect 25 |
| Roles, organisation separation | Works, tested | None found |
| SQL injection, XSS, CSRF | Prepared statements, escaped output, form tokens, strict content policy | None found by reading; needs an outside test |
| File storage | Encrypted, outside the web folder | One key for everything, with no way to change it |
| Database | Account numbers masked | Defect 22. Descriptions readable and kept forever (defect 15) |
| Audit log | Linked chain | Newest entry can be deleted unseen (defect 14) |
| API | Hashed keys, 60 calls a minute, repeat protection | No expiry date, no address limit |
| Malware | None | Scan before any program opens the file |
| PDF programs | Time limit | Same account as the website; password visible for a moment (defect 16) |
| Backup | None | Needs the database, `storage/` and `app_key`, and a tested restore |
| Monitoring | Server error log only | No alerts |

### Cloud, without a rewrite

| Service | For the pilot |
|---|---|
| One Linux server, Mumbai region, private database (RDS) | Yes |
| HTTPS, firewall, daily encrypted backup, alerts | Yes |
| KMS for disk, database and backups; `app_key` in Secrets Manager | Yes |
| S3 for documents | Later. Files are already encrypted by the app |
| Several servers, queue | Later. First needs sessions and files moved off the server |

### Compliance

This is a list of questions for a lawyer, **not legal advice**. It comes from general knowledge and was not checked against current law for this audit.

| Subject | Question or gap | Who |
|---|---|---|
| DPDP Act and Rules | Is YEEDI a processor for the lender, or also a fiduciary? Notice, consent withdrawal, erasure, breach notice, start dates | Lawyer |
| Consent | The app saves a consent reference, not the consent, its purpose or its end date | Lawyer, then code |
| Retention | Files are deleted after 90 days if the purge job is scheduled. Transactions are kept forever | Owner decides |
| RBI | Outsourcing and digital lending rules bind the lender and will reach YEEDI through its contract | Lawyer, lender |
| CERT-In | Incident reporting time, log retention, clock sync. No incident plan exists | Lawyer, then server setup |
| PMLA | Normally the lender's duty. Confirm that YEEDI is not a reporting entity | Lawyer |
| Credit bureau | Needs membership or an authorised route | Partner |
| Account Aggregator | Data users are normally regulated entities. Do not assume YEEDI qualifies | Lawyer, partner |
| Vendors | Hosting and any later provider need data contracts | Lawyer |

## F. Recommended sequence

1. **Safety net:** backup, version control, migrations.
2. **Critical fixes:** defects 18, 19, 20, 21, 22.
3. **Validation tool fields**, while the owner collects consented files.
4. **Fix bank layouts** from the first set.
5. **Fraud rules and financial figures**, each with a written method and a test.
6. **Report additions.**
7. **Server, malware scan, retention, outside security test and legal review.**
8. **Webhooks and pilot.** Then the judging set, then one lender.

The owner's part of steps 3 and 7 should start now, because other people set the pace.

### Backup and rollback plan

| Step | How |
|---|---|
| Before the first change | Copy the project folder, export `fintrust_india`, and store `config.php` separately from both |
| Prove it | Restore on another database and open one invented document |
| Each change | One version-control commit for one task, with both test commands passing |
| Each table change | A numbered `up` and `down` script, run on a copy first |
| Rollback | Return to the last commit, run `down`, run the tests. Restore the export if data is wrong |

The backup holds private data. Keep it encrypted, and never in version control.

## G. Files and tables that need changes

No table changes are needed to fix defects 18 to 22.

| Task | Files | Tables |
|---|---|---|
| Defect 18 | `src/Forensics.php`, `src/Verification.php`, `tests/run.php`, one invented file for `tests/audit.php` | None |
| Defect 19 | `src/Verification.php`, `config.sample.php`, `config.php`, `views/developers.php`, tests | None |
| Defects 20, 21, 25 | `src/Auth.php`, `src/helpers.php`, `public/index.php`, config files, tests | None |
| Defect 22 | MySQL settings and accounts, `config.php` | None |
| Migrations | New `bin/migrate.php`, `database/migrations/` | New `schema_migrations` |
| Validation fields, IFSC | `tests/validate.php`, `validation/`, `src/Statement.php`, `src/Verification.php` | `verifications`: add `ifsc` (may be empty) |
| Fraud rules | `src/Analyzer.php` or a new `src/Rules.php`, `src/Verification.php`, tests | None; `findings` already fits |
| Financial figures | `src/Analyzer.php`, `views/show.php`, a method document | None; stored in `summary_json` |
| Several accounts | New query and page, `src/routes.php` | None for reading; decide after layouts are proven |
| Report additions | `src/Verification.php`, `src/ReportPdf.php`, `views/report.php` | None. Old sealed reports stay as they are |
| Encrypt or expire descriptions | `src/Verification.php`, `bin/purge.php` | `statement_transactions.narration`: larger type |
| Malware scan | `src/Verification.php`, config files | None |
| Audit log copy | New daily command in `bin/` | None |
| Webhooks | New `src/Webhook.php`, `src/routes.php`, a sender command, a page | New `webhook_endpoints`, `webhook_deliveries` |

The API stays compatible: fields are only added, never renamed or removed. **Defect 19 is the exception to watch:** clean files would return `pending_review` instead of `completed`. Both values are already documented.

## H. Prioritised backlog, and I. effort

"Effort" is my own working time in this project, including both test runs. It is an estimate from similar tasks already done here. It leaves out your approval time. Where people outside the code decide the pace, no time is given.

| # | Task | Priority | Status | Effort |
|---|---|---|---|---|
| 1 | Backup and tested restore | P0 | Not started | 10 minutes, plus a safe place from you |
| 2 | Version control, with private files left out | P0 | Not started | 5 minutes |
| 3 | Defect 18: picture over text | P0 | Not started | 15–25 minutes |
| 4 | Defect 19: a person looks at every case during the pilot | P0 | Needs your decision | 10 minutes |
| 5 | Defects 20, 21, 25: sign-in and proxy | P0 | Not started | 15–20 minutes |
| 6 | Defect 22: local database | P0 | Needs your approval; other projects on this PC may use it | 10 minutes |
| 7 | Migrations with rollback | P0 | Not started | 15 minutes |
| 8 | Validation tool: missing fields | P1 | Not started | 20 minutes |
| 9 | Consent form and first 9 files | P1 | Blocked | Owner and lawyer |
| 10 | Fix HDFC, SBI, ICICI layouts | P1 | Blocked by 9 | Unknown until the files are seen |
| 11 | Fraud rules: negative balance, cash, round trips, sudden change, salary, returns, narration | P1 | Not started | 45–60 minutes. False alarms need real files |
| 12 | Financial figures and method document | P1 | Not started | 30–40 minutes |
| 13 | Report: summary, confidence, time, one report ID | P1 | Not started | 20–30 minutes |
| 14 | Evidence images for JPG and PNG; confidence label for scans | P2 | Not started | 15 minutes |
| 15 | Retention and encryption of descriptions | P1 | Needs your decision | 20–30 minutes |
| 16 | Malware scan | P1 | Needs software | 15 minutes after installation |
| 17 | Audit log copy, faster audit page | P2 | Not started | 15 minutes |
| 18 | Server guide and setup files | P1 | Not started | 30 minutes. Hosting account is yours |
| 19 | Incident, retention and access documents | P1 | Not started | 20 minutes for drafts; a lawyer must approve |
| 20 | Outside security test, legal review | P0 before customers | Blocked | Outside companies |
| 21 | Webhooks | P2 | Not started | 30–40 minutes |
| 22 | Several accounts together | P2 | Not started | 30–40 minutes |
| 23 | Picture editing checks, phone photo clean-up | P2 | Blocked by real photos | Unknown. The method must be proven first |
| 24 | QR code | P3 | Not started | 20–30 minutes |
| 25 | Judging set and accuracy report | P0 before customers | Blocked by 9 and 10 | Minutes to run; the files take longest |
| 26 | Pilot with one lender | Last | Blocked by 20 and 25 | Lender sets the pace |

**Smaller option:** tasks 1 to 10, 15, 16, 18, 20 and 25 are enough for a first supervised pilot. The rest can follow what the lender asks for.

## Decisions needed

1. Approve tasks 1 to 7 as the first block?
2. During the pilot, should every case go to a person (task 4)? Recommended: yes.
3. Does another project on this PC use the MySQL account `yeedi`?
4. How long may transaction descriptions be kept?
5. Who will collect consent and the first nine statements?

## What this audit did not check

Real statements, the 6 saved cases, MySQL 8, a real server, the Windows firewall, load with many users, screen readers, and current law. Reading code for security faults does not replace an outside test.
