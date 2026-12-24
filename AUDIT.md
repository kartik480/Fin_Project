# Audit of YEEDI FINTRUST AI, 23 December 2026

**Verdict: not ready for production. Ready for a supervised pilot with invented or consented statements, where a person checks every result.**

What works does real work: no made-up results, random scores or fake provider replies were found. But only bank statements are verified. Identity, business, tax, credit and bank confirmation do not run.

## How far this audit goes

- It read the code from form to report, then ran it. The auditor also wrote part of the code, so this is **not** an independent audit. A production decision needs an outside tester.
- Tests ran on Linux with PHP 8.3, Poppler 24.02 and a throwaway SQLite database. Both test commands were then repeated on the owner's Windows PC on 23 December 2026 (PHP 8.2.12, Poppler 26.09.0), with the same results. `tests/run.php` also passed there on an empty MariaDB 10.4.32 database. MySQL 8 is untested.
- All altered documents are invented. The results show which tricks are caught, not a real-world accuracy rate.
- One real Federal Bank statement was checked on the owner's computer with a copy of the logic: 617 rows, no balance breaks, printed totals match, and the new page checks raised nothing.

## Test results after the fixes

| Test | Result | How to repeat |
|---|---|---|
| Automated tests | 155 passed, 0 failed; 157 after defect 17 was fixed, 166 with the PDF report, 179 with scans, 182 with the accuracy tool, 196 after pilot block 1, 201 after block 2, 218 with the payment patterns, 227 with the monthly figures, 230 with them in the report, 233 with the report ID, 237 with the data check (238 on MySQL, with the test of uploads at the same moment) | `php tests/run.php` |
| Altered copies | 26 of 27 caught | `php tests/audit.php` |
| Untouched originals | 2 of 2 with no false alarm | same |
| Broken or unsupported files | 7 of 7 refused with a reason | same |
| Attack and click tests over HTTP and in Chromium, 56 pages | 90 passed, 0 failed | not in the project |
| Totals, balances, monthly sums and average balance against a separate Python calculation | all equal | not in the project |
| 150-page PDF, 5,250 rows | 2.3 seconds, 60 MB | not in the project |

## Defects found

Before the fixes, 146 automated tests passed and 1 failed, and 7 of the 27 altered copies were reported as "no anomalies detected".

| # | Defect | Severity | State |
|---|---|---|---|
| 1 | A white box hid an EMI row and the case completed as clean | High | Fixed: figures in the file but not visible on the page are flagged |
| 2 | A picture pasted over a figure was not noticed | High | Fixed |
| 3 | Balances redone but printed totals left unchanged was not noticed | High | Fixed: printed totals are compared |
| 4 | Missing pages were not noticed | High | Fixed where the statement prints "Page x of y" |
| 5 | Transactions dated in the future were accepted | High | Fixed |
| 6 | Four or more edited amounts in another font escaped the font check | Medium | Fixed |
| 7 | When a PDF check could not run, the case still completed without review | High | Fixed: it goes to a reviewer |
| 8 | An outside PDF program had no time limit, so one bad file could hold the server | High | Fixed: stopped after 60 seconds |
| 9 | An Aadhaar or PAN number could be saved as the customer reference | High | Fixed: refused by checksum or pattern |
| 10 | There was no way to erase one case | High | Fixed: `php bin/erase-case.php REFERENCE` |
| 11 | Script detection failed on older Poppler (the 1 failed test) | Medium | Fixed |
| 12 | The PHP test server showed `public/.htaccess` (no secrets in it) | Low | Fixed |
| 13 | A fully rebuilt statement with correct arithmetic passes | High | **Open.** Only data from the bank can catch this |
| 14 | Deleting the newest audit log entry in the database is not noticed | Medium | **Open.** Needs a copy of the last entry kept outside the database |
| 15 | Transaction descriptions stay in the database without encryption or an expiry date | High | **Fixed in the program, 24 December 2026.** Encrypted, and removed after `description_days` (90 by default). An existing database also needs migration 001 and `bin/encrypt-descriptions.php` |
| 16 | The PDF password is visible to other accounts on the server for a moment | Medium | **Open.** Poppler accepts it only this way |
| 18 | A picture over the whole page could hide other figures, and the file completed as clean | Critical | Fixed: the page is read and compared with its text. Letters drawn as shapes over the text are not covered yet |
| 19 | A clean PDF completed without a person, although a perfect fake also looks clean | High | Fixed: a person reviews every case unless `review_all` is off |
| 20 | Password guessing from many addresses was not limited | High | Fixed: 20 failures in 15 minutes stop sign-in for that email |
| 21 | Behind a load balancer, visitors would share one address and cookies would not be marked secure | High | Fixed: `trusted_proxies`. Tested with made-up requests, not a real load balancer |
| 22 | The app used the MySQL `root` account without a password | High | Partly fixed: own limited login. `root` still has no password on the owner's PC, and MySQL still listens on every address, because other projects use that server |
| 23 | No way to change the database step by step and undo it | High | Fixed: `bin/migrate.php` |
| 24 | No version control | High | Fixed: Git, on this PC only |
| 25 | Two-step sign-in was optional for officers and reviewers, and sessions had no total limit | Medium | Fixed: required for everyone; sessions end after 10 hours |
| 17 | A CSV or Excel file completes without review, although anyone can edit one | Medium | Fixed after the audit: every such case goes to a reviewer, and the headline still says "unable to verify" |

## Feature matrix

"Fully implemented and tested" means it ran correctly in this audit's environment, within the limits shown.

| Feature | Status | Evidence or gap |
|---|---|---|
| CSV statement reading | FULLY IMPLEMENTED AND TESTED | Rows, order, Dr/Cr column, bad rows counted |
| Excel (.xlsx) statement reading, added after the audit | FULLY IMPLEMENTED AND TESTED | Same 25 rows as CSV from 4 writing methods; damaged, oversized and locked files refused |
| PDF statement reading | PARTIALLY IMPLEMENTED | Invented HDFC and Federal layouts and one real Federal file; other bank layouts untested |
| Password-protected PDF | FULLY IMPLEMENTED AND TESTED | Right, wrong and missing password; altered locked file caught |
| Balance and printed-total check | FULLY IMPLEMENTED AND TESTED | Files 03, 04, 05, 15, 16, 24, 25, 28 |
| Money summary | FULLY IMPLEMENTED AND TESTED | Equal to a separate calculation |
| Transaction types | PARTIALLY IMPLEMENTED | Read from description words and UPI codes; can be wrong |
| PDF editing signs | PARTIALLY IMPLEMENTED | Files 07 to 14 and 18 to 22, 29; no image-editing analysis |
| Fully rebuilt fake statement | TEST FAILED | File 06 passes as clean |
| Digital signature: changed after signing | FULLY IMPLEMENTED AND TESTED | Tests with invented certificates |
| Digital signature: trusted signer | NOT IMPLEMENTED | Always "signer not confirmed" |
| Repeat file and earlier-file comparison | FULLY IMPLEMENTED AND TESTED | Automated tests |
| Fraud indicators | PARTIALLY IMPLEMENTED | Fixed rules, listed in FRAUD-RULES.md. Limits not yet measured on real statements; no mule-account checks |
| Salary comparison | PARTIALLY IMPLEMENTED | Compares with credits only; not saved, no check code |
| Confidence labels | PARTIALLY IMPLEMENTED | Fixed low, medium or high per rule; not random, but not measured |
| Risk score | NOT IMPLEMENTED | Always "not checked" |
| Evidence images | FULLY IMPLEMENTED AND TESTED | Numbered boxes drawn; not available for locked files |
| Maker-checker review | FULLY IMPLEMENTED AND TESTED | Own case refused; two decisions at once, one counts |
| Report, versions, check code | FULLY IMPLEMENTED AND TESTED | Edited report and wrong code refused |
| Report as a PDF file, added after the audit | FULLY IMPLEMENTED AND TESTED | Made from the sealed snapshot; check code read from the file passes; Indian scripts are marked, not drawn |
| Report as an Excel file | NOT IMPLEMENTED | JSON and CSV only |
| REST API and PHP client | FULLY IMPLEMENTED AND TESTED | Key, limit, repeat calls, 4 identical calls at once |
| Webhooks | NOT IMPLEMENTED | |
| Sign-in, two-step, roles | FULLY IMPLEMENTED AND TESTED | Lockout, role pages, code reuse |
| Separation of organisations | FULLY IMPLEMENTED AND TESTED | 8 case pages, API and decisions refused |
| Audit log: changed entry | FULLY IMPLEMENTED AND TESTED | Change detected |
| Audit log: newest entry deleted | TEST FAILED | Not detected |
| Document encryption, timed deletion, erasure | PARTIALLY IMPLEMENTED | Files only; descriptions are not encrypted and do not expire |
| MySQL operation | PARTIALLY IMPLEMENTED | The automated tests pass on MariaDB 10.4.32; MySQL 8 is untested |
| Scans and photos (PDF, JPG, PNG), added after the audit | PARTIALLY IMPLEMENTED | Tested with Tesseract 5.5.6 on pictures of invented samples: an altered salary breaks at its row. Paper scans and phone photos are untested; pictures are not checked for editing |
| Old .xls | NOT IMPLEMENTED | Refused with a reason |
| Malware scan | NOT IMPLEMENTED | |
| PAN, Aadhaar, CKYC, passport and other identity checks | EXTERNAL API REQUIRED | Shown as "not checked" |
| GST, MCA and other business checks | EXTERNAL API REQUIRED | |
| Account ownership and bank confirmation | EXTERNAL API REQUIRED | |
| Credit bureau, Account Aggregator | EXTERNAL API REQUIRED | |
| AML and sanctions screening | EXTERNAL API REQUIRED | No code yet either |
| Global division, billing | NOT IMPLEMENTED | The website says planned |

## What the brief asked to look for

| Item | Found |
|---|---|
| Mock functions, hardcoded results, random scores, fake API replies | None. Checks that do not run say "not checked" |
| Buttons that do nothing | None on the 56 pages opened as admin |
| Missing programs | Poppler is needed for PDF. Without it, PDF is refused |
| Security | Defects 8, 12, 14, 16 |
| Wrong forensic conclusions, missing evidence | Defects 1 to 7, 11, 13, 17 |
| Wrong calculations | None in the figures compared |
| Crashes | None in the odd and broken inputs tried |
| Privacy | Defects 9, 10, 15, and the files below |

## Blockers before production

1. Test real, consented statements from each bank you will accept, and measure misses and false alarms.
2. Run both test commands on the real server with MySQL.
3. Get an outside security test.
4. Get a legal review of consent, retention and the DPDP Act.
5. Decide how long transaction descriptions are kept, and encrypt or delete them.
6. Add a malware scan for uploads.
7. Serve over HTTPS, with a MySQL user that is not root, and test restoring a backup with `app_key`.
8. Connect a bank data source, or tell customers plainly that a perfect fake can pass.

## Remove now

- The unlocked bank statement PDF and `layout-masked.txt` in the project folder.
- `storage/dev-login.txt`, after changing that password.
