# YEEDI FINTRUST AI: Phase 1 validation report

## The answer first

**Accuracy on real bank statements is not proven. Not one real statement has been measured,** because `validation/files/` is empty. All 21 real cases are blocked until consented files arrive.

To find faults meanwhile, I made 55 **invented** statements in the style of HDFC, SBI and ICICI. 0 of 26 unaltered files passed every check, and 10 of 29 altered files were caught. **These numbers say nothing about real accuracy.** The styles follow my own knowledge of the banks' layouts and were not compared with real files.

**The program is not ready for a pilot.** Three faults could give wrong figures without a clear reason. They were fixed afterwards; see the update below.

## Update: block A is done

Defects 1, 2 and 3 are fixed. **Sections 3 to 7 below show the results before the fix** and stay unchanged as evidence.

| Invented files, three banks | Before | After block A |
|---|---|---|
| Unaltered files read with every balance, total and count right | 14 of 23 | 20 of 20 |
| Rows exactly right (date, amounts, balance) | 932 of 1057 | 948 of 948 |
| False alarms | 8 of 23 | 0 of 20 |
| Unaltered files refused | 3 of 26 | 6 of 26 |
| Altered files caught | 10 of 29 | 15 of 29 |

- Refusals rose because three partly read photos are now refused with advice, instead of becoming cases with missing rows. The limit is more than 1 unread line in 10. It is a chosen limit, not one measured on real files.
- A small file can be refused for one unread line, for example 1 of 5.
- Six new tests failed before the fix and pass now. All tests: 244 passed on SQLite, 245 on MariaDB, 0 failed. `tests/audit.php`: 26 caught, 1 missed, 0 false alarms.
- Saved cases were not changed. A case saved before the fix may still show an old reading fault; upload the file again to check it.
- Results of block A alone are in Git, commit `68271b9`.

**This is still no evidence about real statements.**

## Update: block B is done

Defects 4 and 5 are fixed, with no database change.

| Invented files, three banks | After A | After B |
|---|---|---|
| Printed period read right, both dates | Not read | 20 of 20 |
| Unaltered files that pass every check | 0 of 26 | 5 of 26 |
| Altered files caught by signs in the file itself | 15 of 29 | 18 of 29 |
| Duplicate tests passed | 12 of 18 | 18 of 18 |
| False alarms | 0 of 20 | 0 of 20 |

- `PERIOD_GAP`: more than 31 days at one end of the printed period hold no transactions. `OUTSIDE_PERIOD`: transactions lie outside it. A changed period with a smaller gap, or a gap in the middle, is not noticed.
- `SAME_ROWS_OTHER_CUSTOMER`: at least 3 transactions have the same date, amount and balance as another customer's case in the same organisation. It does not count as catching an altered file above.
- That check looks closer only at cases with the same last 4 account digits or an equal opening, closing or total figure, and at the 20 newest of them. If all of these were changed, it finds nothing. Two uploads at the same moment do not see each other.
- Joint accounts and second applications also raise it. The limits are chosen, not measured on real files.
- All tests: 255 passed on SQLite, 256 on MariaDB, 0 failed. `tests/audit.php`: 26 caught, 1 missed, 0 false alarms. It now puts each file in its own organisation, so that a copy cannot be caught through its original.
- Results of block B alone are in Git, commit `43ccc9e`, code fingerprint `aa297a7edd275b6bb8b7805dca13fb32e7d0ab156f064b60a65cce00841306c8`.

## Update: block C is done

Defects 6, 7, 9, 10 and 11 are fixed, with no database change.

| Invented files, three banks | After B | After C |
|---|---|---|
| Unaltered files that pass every check | 5 of 26 | 14 of 26 |
| Descriptions read exactly | 526 of 948 | 991 of 1008 |
| Salary rows right, unaltered files | 12 of 20 | 21 of 21 |
| EMI rows right, unaltered files | 13 of 20 | 21 of 21 |
| Last 4 account digits right | 18 of 20 | 21 of 21 |
| IFSC right | 17 of 20 | 21 of 21 |
| Unaltered files refused | 6 of 26 | 5 of 26 |
| Altered files caught by signs in the file itself | 18 of 29 | 18 of 29 |
| False alarms | 0 of 20 | 0 of 21 |

- Salary and EMI rows count as right when the program marks them as salary, EMI, **likely** salary or **likely** EMI. The report shows which.
- These rules were built with this same invented set in view, so real files can give lower numbers.
- Likely salary: 3 or more payments from one payer, 24 to 37 days apart, amounts within 25%, not UPI, cash or cheque, and only if no description says salary. Rent or a regular client can look the same. A salary that jumps by more than 25% is missed, also when the jump was made by editing: 6 altered SBI style files show this.
- Likely EMI: a mandate (NACH, ACH or ECS) to a finance company in 2 or more months. Other regular mandates are named as "not counted", so the report no longer says 0.00 when a loan is possible.
- Of the 12 unaltered files that do not pass, 5 pictures are refused (defect 8) and 7 scans or pictures have a few letters of a description misread.
- All tests: 272 passed on SQLite, 273 on MariaDB, 0 failed. `tests/audit.php`: 26 caught, 1 missed, 0 false alarms.
- Results of block C alone are in Git, commit `2c92a2d`, code fingerprint `04368876bb26f4a8249f066611f0d9a0abe779ccb0f737247965bd1cb1126cf7`.

## Update: block D is done

Defect 8 is **handled, not cured**. A photo that cannot be read well enough is refused with clear advice, but the program does not read photos any better than before.

- 5 of the 6 invented photos are refused: all 3 poor ones and 2 of the 3 mild ones. Expect many real phone photos to be refused.
- The message asks for the bank's original file first, then a scan, then explains how to take a usable photo. Before, 2 of the 5 were told only that the layout is not supported.
- A PDF, CSV or Excel file with unread lines is no longer told to send a better picture.
- The other measures did not change: 14 of 26 unaltered files pass every check, 18 of 29 altered files caught, 0 of 21 false alarms, 18 of 18 duplicate tests.
- All tests: 277 passed on SQLite, 278 on MariaDB, 0 failed. `tests/audit.php`: 26 caught, 1 missed, 0 false alarms.
- Results: [tests/phase1-results.json](tests/phase1-results.json), code fingerprint `89cd912d1c204085cd108033d3295163593eb549d6b5c49feb32805963fddec0`.
- Straightening photos would need PHP's `gd` extension. Decide this after real photos have been tried.

**All approved fixes of this report are built. What is missing is proof on real statements:** `validation/files/` is empty, so real accuracy is still unknown.

## 1. Backup

| Item | Result |
|---|---|
| Commit and tag | `8bb166a`, tag `phase1-start` (on this PC only) |
| Database | `backups/20261223-phase1-start/fintrust_india.sql` |
| Restore into the empty test database | 13 of 13 tables have the same checksum and row count |
| Stored files, program and key | 9 stored files and the key identical; all 171 program files unpack |

The key is in a separate folder, `backups/20261223-phase1-start-key`. Copy both off this PC, to two different places.

## 2. Real statements: test plan

| Case | Bank | Format | Accuracy | Status |
|---|---|---|---|---|
| REAL-HDFC-PDF | HDFC | Native PDF | Not measured | Blocked: no file |
| REAL-HDFC-SCAN | HDFC | Scanned PDF | Not measured | Blocked: no file |
| REAL-HDFC-JPG | HDFC | JPG | Not measured | Blocked: no file |
| REAL-HDFC-PNG | HDFC | PNG | Not measured | Blocked: no file |
| REAL-HDFC-PHOTO | HDFC | Phone photo | Not measured | Blocked: no file |
| REAL-HDFC-XLSX | HDFC | Excel | Not measured | Blocked: no file |
| REAL-HDFC-CSV | HDFC | CSV | Not measured | Blocked: no file |
| REAL-SBI-PDF | SBI | Native PDF | Not measured | Blocked: no file |
| REAL-SBI-SCAN | SBI | Scanned PDF | Not measured | Blocked: no file |
| REAL-SBI-JPG | SBI | JPG | Not measured | Blocked: no file |
| REAL-SBI-PNG | SBI | PNG | Not measured | Blocked: no file |
| REAL-SBI-PHOTO | SBI | Phone photo | Not measured | Blocked: no file |
| REAL-SBI-XLSX | SBI | Excel | Not measured | Blocked: no file |
| REAL-SBI-CSV | SBI | CSV | Not measured | Blocked: no file |
| REAL-ICICI-PDF | ICICI | Native PDF | Not measured | Blocked: no file |
| REAL-ICICI-SCAN | ICICI | Scanned PDF | Not measured | Blocked: no file |
| REAL-ICICI-JPG | ICICI | JPG | Not measured | Blocked: no file |
| REAL-ICICI-PNG | ICICI | PNG | Not measured | Blocked: no file |
| REAL-ICICI-PHOTO | ICICI | Phone photo | Not measured | Blocked: no file |
| REAL-ICICI-XLSX | ICICI | Excel | Not measured | Blocked: no file |
| REAL-ICICI-CSV | ICICI | CSV | Not measured | Blocked: no file |

This is one file for each cell, the least that shows a layout works. The targets in `tests/validate.php` need 30 unaltered and 30 altered files for each bank. The steps are in [validation/README.md](validation/README.md).

## 3. Invented statements: each check

Only unaltered files that could be read are counted, except in the last four lines. "Period" is the period printed on the statement.

| Check | HDFC style | SBI style | ICICI style |
|---|---|---|---|
| Bank name | 8 of 8 (100.0%) | 8 of 8 (100.0%) | 7 of 7 (100.0%) |
| Account number, last 4 | 7 of 8 (87.5%) | 6 of 8 (75.0%) | 7 of 7 (100.0%) |
| IFSC | 8 of 8 (100.0%) | 5 of 8 (62.5%) | 6 of 7 (85.7%) |
| Period start | 7 of 8 (87.5%) | 7 of 8 (87.5%) | 7 of 7 (100.0%) |
| Period end | 0 of 8 (0.0%) | 0 of 8 (0.0%) | 0 of 7 (0.0%) |
| Opening balance | 2 of 8 (25.0%) | 7 of 8 (87.5%) | 7 of 7 (100.0%) |
| Closing balance | 7 of 8 (87.5%) | 8 of 8 (100.0%) | 7 of 7 (100.0%) |
| Transaction dates | 313 of 336 (93.2%) | 313 of 372 (84.1%) | 307 of 312 (98.4%) |
| Descriptions | 120 of 336 (35.7%) | 120 of 372 (32.3%) | 303 of 312 (97.1%) |
| Debit and credit amounts | 312 of 336 (92.9%) | 349 of 372 (93.8%) | 307 of 312 (98.4%) |
| Running balance | 313 of 336 (93.2%) | 349 of 372 (93.8%) | 307 of 312 (98.4%) |
| Salary rows | 6 of 8 (75.0%) | 0 of 8 (0.0%) | 6 of 7 (85.7%) |
| EMI rows | 0 of 8 (0.0%) | 6 of 8 (75.0%) | 6 of 7 (85.7%) |
| Transaction count | 7 of 8 (87.5%) | 6 of 8 (75.0%) | 6 of 7 (85.7%) |
| Total debits | 7 of 8 (87.5%) | 6 of 8 (75.0%) | 6 of 7 (85.7%) |
| Total credits | 7 of 8 (87.5%) | 6 of 8 (75.0%) | 7 of 7 (100.0%) |
| **Adding-up judged correctly, with altered files** | 10 of 18 | 15 of 17 | 16 of 17 |
| **False alarms (lower is better)** | 5 of 8 | 2 of 8 | 1 of 7 |
| **Refused files (lower is better)** | 0 of 8 | 2 of 10 | 1 of 8 |
| **Altered files caught** | 1 of 10 | 3 of 9 | 6 of 10 |

How to read it:

- **Every file fails on the period end,** because the program never reads the printed period. That one gap makes the pass rate zero.
- **HDFC style, altered files:** most count as "unclear" because the same false alarm appears on unaltered files too.
- Salary and EMI are judged by the program's category. Some invented payments deliberately leave out the word "salary" or "EMI".
- The IFSC codes are invented with seven zeros, which is harder for a scanner than most real codes.
- The phone photos were made by computer from a page: one mild, one poor. Real photos may give other results.

## 4. Forensics and fraud

| Test set | Result |
|---|---|
| `tests/audit.php`, 27 altered PDFs in one invented layout | 26 caught, 1 missed |
| The same set, 2 originals | 0 false alarms |
| Invented three-bank set, altered files | 10 of 29 caught |
| Duplicate tests | 12 of 18 passed |

**Alterations it does not detect**

- A statement rebuilt from the start, with correct arithmetic. This is a limit of any check that looks only at the file. Only a bank signature or the bank itself can settle it.
- The same rebuilt statement after printing and scanning.
- An edited CSV or Excel file that still adds up.
- A removed row with new balances, when the statement prints no totals.
- A changed printed period.

**Pictures:** no check looks for editing in a scan or photo. A pasted figure is caught only if the arithmetic breaks. The program does say so in each case.

**Duplicates:** an identical file is always found. The same statement for another customer is missed if one byte differs or if it is a scan.

| Case | Test | Actual | Time | Result |
|---|---|---|---|---|
| HDFC-DUP-0 | First upload | No sign | 0.75 s | Pass |
| HDFC-DUP-1 | Same file, same customer | REPEAT_FILE | 0.6 s | Pass |
| HDFC-DUP-2 | Same file, another customer | REPEAT_FILE | 0.59 s | Pass |
| HDFC-DUP-3 | Rebuilt statement, same customer sent the original before | DIFFERS_FROM_EARLIER_FILE | 0.67 s | Pass |
| HDFC-DUP-4 | Same statement with one byte changed, another customer | No sign | 0.68 s | **Fail** |
| HDFC-DUP-5 | Scan of the same statement, another customer | No sign | 4.61 s | **Fail** |
| SBI-DUP-0 | First upload | No sign | 0.63 s | Pass |
| SBI-DUP-1 | Same file, same customer | REPEAT_FILE | 0.6 s | Pass |
| SBI-DUP-2 | Same file, another customer | REPEAT_FILE | 0.66 s | Pass |
| SBI-DUP-3 | Rebuilt statement, same customer sent the original before | DIFFERS_FROM_EARLIER_FILE | 0.64 s | Pass |
| SBI-DUP-4 | Same statement with one byte changed, another customer | No sign | 0.7 s | **Fail** |
| SBI-DUP-5 | Scan of the same statement, another customer | No sign | 5.39 s | **Fail** |
| ICICI-DUP-0 | First upload | No sign | 0.63 s | Pass |
| ICICI-DUP-1 | Same file, same customer | REPEAT_FILE | 0.59 s | Pass |
| ICICI-DUP-2 | Same file, another customer | REPEAT_FILE | 0.57 s | Pass |
| ICICI-DUP-3 | Rebuilt statement, same customer sent the original before | DIFFERS_FROM_EARLIER_FILE | 0.63 s | Pass |
| ICICI-DUP-4 | Same statement with one byte changed, another customer | No sign | 0.67 s | **Fail** |
| ICICI-DUP-5 | Scan of the same statement, another customer | No sign | 3.8 s | **Fail** |

## 5. Defects, most important first

| # | Priority | Defect | Seen in | Files | Tables |
|---|---|---|---|---|---|
| 1 | Critical | **Wrong opening balance.** In a summary line with counts between the amounts, "Debits" is taken as the opening balance. Every such file gets a false alarm | HDFC style, PDF and pictures | `src/Statement.php:243` | None |
| 2 | Critical | **Rows lost without a warning.** When a date is printed over two lines, 39 of 60 rows were read, with wrong years, and nothing was reported as unread | SBI style PDF | `src/Statement.php:193`, `:248`, `:257` | None |
| 3 | Critical | **A nearly unread file becomes a case.** One poor photo gave 1 row of 24 and still got totals, with only a warning | HDFC style photo | `src/Verification.php:133`, `src/Statement.php` | None |
| 4 | High | **Printed period ignored.** The period shown is the first and last transaction, so missing months and a changed period go unseen | All | `src/Statement.php`, `src/Verification.php:60` | None if kept in `verifications.summary_json` |
| 5 | High | **One statement for two customers** is found only if the file is identical | All | `src/Verification.php:40`, `:167` | `verifications`, `statement_transactions`: read only |
| 6 | High | **Reference number and value date end up in the description** | HDFC and SBI style, PDF and pictures | `src/Statement.php` (`pdfText`) | None |
| 7 | Medium | Salary and EMI are missed when the description lacks those words | HDFC style EMI, SBI style salary | `src/Analyzer.php:11`, `:16`, `src/Rules.php` | None |
| 8 | Medium | Phone photos: rows lost in two of three mild photos; all poor ones failed | Photos | `src/Scan.php` | None |
| 9 | Medium | Account number not read when `_` stands before it | SBI style Excel and CSV | `src/Statement.php:316` | None |
| 10 | Medium | An `.xls` file that is really text is refused | SBI style | `src/Verification.php:95` | None |
| 11 | Low | IFSC lost in a scan, probably because 0 is read as the letter O | SBI and ICICI style | `src/Statement.php:320` | None |

Whether 1, 2, 6, 9 and 10 happen with real files depends on the real layouts. One consented file of each bank will show it.

## 6. Recommended fixes

Times are my own working time, with tests. They leave out your review.

| Block | Fix | Time |
|---|---|---|
| **A. Stop wrong figures** (1, 2, 3) | Match summary amounts to their headings. Join a date printed over two lines. Report every PDF line with amounts but no date. Refuse a file when too many lines are unread | About 20 minutes |
| **B. Close the fraud gaps** (4, 5) | Read the printed period, compare it with the transactions and show both. Compare transactions across customers of the same organisation | About 25 minutes |
| **C. Better reading** (6, 7, 9, 10, 11) | Leave out the reference and value-date columns. Find salary and EMI by regular payments, marked "likely". Fix the small reading faults | About 30 minutes |
| **D. Photos** (8) | Refuse a poor photo with clear advice. Straightening photos would need PHP's `gd` extension, which is off | About 15 minutes for the refusal |

No block needs a database change. Start with A, then test with real files before C: a real layout may change what C needs.

**Needs your decision:** in block A, how many unread lines make a file unusable. I suggest refusing it when more than 1 line in 10 is unread.

## 7. Every invented case

"Checks right" counts up to 17 checks for a file. A row check is right only if it is right in every row. "Unclear" means there was a warning, but also a misread figure, so it does not count as caught.

| Case | Format | Expected | Actual | Checks right | Rows right | Time | Result | Errors |
|---|---|---|---|---|---|---|---|---|
| HDFC-PDF | PDF | All right, no alarm | False alarm | 12 of 17 (71%) | 60 of 60 | 0.66 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 60 rows. Signs: `BALANCE_BREAK` |
| HDFC-SCAN | PDF | All right, no alarm | False alarm | 12 of 17 (71%) | 60 of 60 | 4.13 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 60 rows. Signs: `BALANCE_BREAK` `SCAN_AMOUNT_UNSURE` |
| HDFC-PNG | PNG | All right, no alarm | False alarm | 12 of 17 (71%) | 24 of 24 | 1.44 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 24 rows. Signs: `BALANCE_BREAK` |
| HDFC-JPG | JPG | All right, no alarm | False alarm | 12 of 17 (71%) | 24 of 24 | 1.36 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 24 rows. Signs: `BALANCE_BREAK` |
| HDFC-PHOTO-GOOD | JPG | All right, no alarm | False alarm | 11 of 17 (65%) | 24 of 24 | 1.4 s | **Fail** | Period end, Salary rows, EMI rows, Opening balance, Descriptions 24 rows. Signs: `BALANCE_BREAK` |
| HDFC-PHOTO-POOR | JPG | All right, no alarm | Clean | 3 of 17 (18%) | 0 of 24 | 1.3 s | **Fail** | Account number, last 4, Period start, Period end, Salary rows, EMI rows, Transaction count, Opening balance, Closing balance, Total debits, Total credits, Transaction dates 23 rows, Debit and credit amounts 24 rows, Running balance 23 rows, Descriptions 24 rows. Signs: `SCAN_AMOUNT_UNSURE` `ROWS_UNREAD` `UNUSUAL_NARRATION` |
| HDFC-XLSX | XLSX | All right, no alarm | Clean | 15 of 17 (88%) | 60 of 60 | 0.01 s | **Fail** | Period end, EMI rows |
| HDFC-CSV | CSV | All right, no alarm | Clean | 15 of 17 (88%) | 60 of 60 | 0.01 s | **Fail** | Period end, EMI rows |
| HDFC-ALT-AMOUNT | PDF | Caught | Unclear | 13 of 17 (76%) | 60 of 60 | 0.58 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 60 rows. Signs: `BALANCE_BREAK` `PAY_CHANGED` |
| HDFC-ALT-BALANCES | PDF | Caught | Unclear | 13 of 17 (76%) | 60 of 60 | 0.64 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 60 rows. Signs: `BALANCE_BREAK` `PAY_CHANGED` |
| HDFC-ALT-ROW-GONE | PDF | Caught | Unclear | 13 of 17 (76%) | 59 of 59 | 0.56 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 59 rows. Signs: `BALANCE_BREAK` |
| HDFC-ALT-WHITE-BOX | PDF | Caught | Caught | 10 of 17 (59%) | 59 of 60 | 0.55 s | Pass | Period end, EMI rows, Opening balance, Total debits, Total credits, Debit and credit amounts 1 rows, Descriptions 60 rows. Signs: `BALANCE_BREAK` `TEXT_OVERLAP` |
| HDFC-ALT-REBUILT | PDF | Caught | Unclear | 12 of 17 (71%) | 60 of 60 | 0.6 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 60 rows. Signs: `BALANCE_BREAK` `PAY_CHANGED` |
| HDFC-ALT-REBUILT-SCAN | PDF | Caught | Unclear | 12 of 17 (71%) | 60 of 60 | 3.97 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 60 rows. Signs: `BALANCE_BREAK` `SCAN_AMOUNT_UNSURE` `PAY_CHANGED` |
| HDFC-ALT-PERIOD | PDF | Caught | Unclear | 11 of 17 (65%) | 60 of 60 | 0.55 s | **Fail** | Period start, Period end, EMI rows, Opening balance, Descriptions 60 rows. Signs: `BALANCE_BREAK` |
| HDFC-ALT-PHOTO-AMOUNT | JPG | Caught | Unclear | 13 of 17 (76%) | 24 of 24 | 1.41 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 24 rows. Signs: `BALANCE_BREAK` `PAY_CHANGED` |
| HDFC-ALT-PHOTO-BALANCES | JPG | Caught | Unclear | 13 of 17 (76%) | 24 of 24 | 1.44 s | **Fail** | Period end, EMI rows, Opening balance, Descriptions 24 rows. Signs: `BALANCE_BREAK` `PAY_CHANGED` |
| HDFC-ALT-CSV | CSV | Caught | Missed | 15 of 17 (88%) | 60 of 60 | 0.01 s | **Fail** | Period end, EMI rows. Signs: `PAY_CHANGED` |
| SBI-PDF | PDF | All right, no alarm | Clean | 14 of 17 (82%) | 60 of 60 | 0.57 s | **Fail** | Period end, Salary rows, Descriptions 60 rows |
| SBI-SCAN | PDF | All right, no alarm | Clean | 13 of 17 (76%) | 60 of 60 | 4.4 s | **Fail** | IFSC, Period end, Salary rows, Descriptions 60 rows |
| SBI-PNG | PNG | All right, no alarm | Clean | 13 of 17 (76%) | 24 of 24 | 1.52 s | **Fail** | IFSC, Period end, Salary rows, Descriptions 24 rows |
| SBI-JPG | JPG | All right, no alarm | Clean | 13 of 17 (76%) | 24 of 24 | 1.55 s | **Fail** | IFSC, Period end, Salary rows, Descriptions 24 rows |
| SBI-PHOTO-GOOD | JPG | All right, no alarm | False alarm | 6 of 17 (35%) | 22 of 24 | 1.49 s | **Fail** | Period end, Salary rows, EMI rows, Transaction count, Total debits, Total credits, Transaction dates 2 rows, Debit and credit amounts 2 rows, Running balance 2 rows, Descriptions 24 rows. Signs: `BALANCE_BREAK` `ROWS_UNREAD` |
| SBI-PHOTO-POOR | JPG | All right, no alarm | Refused | – | – | 1.29 s | **Fail** | No transactions could be read from this file. Its layout is not supported yet. |
| SBI-XLSX | XLSX | All right, no alarm | Clean | 14 of 17 (82%) | 60 of 60 | 0.02 s | **Fail** | Account number, last 4, Period end, Salary rows |
| SBI-CSV | CSV | All right, no alarm | Clean | 14 of 17 (82%) | 60 of 60 | 0.01 s | **Fail** | Account number, last 4, Period end, Salary rows |
| SBI-PDF-DATE-2-LINES | PDF | All right, no alarm | False alarm | 4 of 17 (24%) | 3 of 60 | 0.56 s | **Fail** | Period start, Period end, Salary rows, EMI rows, Transaction count, Opening balance, Total debits, Total credits, Transaction dates 57 rows, Debit and credit amounts 21 rows, Running balance 21 rows, Descriptions 60 rows. Signs: `BALANCE_BREAK` `DATES_OUT_OF_ORDER` `FUTURE_DATE` |
| SBI-XLS-TEXT | XLS | All right, no alarm | Refused | – | – | 0 s | **Fail** | Upload a PDF, CSV, Excel (.xlsx), JPG or PNG statement. |
| SBI-ALT-AMOUNT | PDF | Caught | Caught | 14 of 17 (82%) | 60 of 60 | 0.59 s | Pass | Period end, Salary rows, Descriptions 60 rows. Signs: `BALANCE_BREAK` |
| SBI-ALT-ROW-GONE | PDF | Caught | Missed | 14 of 17 (82%) | 59 of 59 | 0.57 s | **Fail** | Period end, Salary rows, Descriptions 59 rows |
| SBI-ALT-WHITE-BOX | PDF | Caught | Caught | 11 of 17 (65%) | 59 of 60 | 0.53 s | Pass | Period end, Salary rows, Total debits, Total credits, Debit and credit amounts 1 rows, Descriptions 60 rows. Signs: `BALANCE_BREAK` `TEXT_OVERLAP` |
| SBI-ALT-REBUILT | PDF | Caught | Missed | 14 of 17 (82%) | 60 of 60 | 0.57 s | **Fail** | Period end, Salary rows, Descriptions 60 rows |
| SBI-ALT-REBUILT-SCAN | PDF | Caught | Missed | 13 of 17 (76%) | 60 of 60 | 4.26 s | **Fail** | IFSC, Period end, Salary rows, Descriptions 60 rows |
| SBI-ALT-PERIOD | PDF | Caught | Missed | 13 of 17 (76%) | 60 of 60 | 0.55 s | **Fail** | Period start, Period end, Salary rows, Descriptions 60 rows |
| SBI-ALT-PHOTO-AMOUNT | JPG | Caught | Caught | 13 of 17 (76%) | 24 of 24 | 1.5 s | Pass | IFSC, Period end, Salary rows, Descriptions 24 rows. Signs: `BALANCE_BREAK` |
| SBI-ALT-PHOTO-BALANCES | JPG | Caught | Missed | 13 of 17 (76%) | 24 of 24 | 1.42 s | **Fail** | IFSC, Period end, Salary rows, Descriptions 24 rows. Signs: `SCAN_AMOUNT_UNSURE` |
| SBI-ALT-CSV | CSV | Caught | Missed | 14 of 17 (82%) | 60 of 60 | 0.01 s | **Fail** | Account number, last 4, Period end, Salary rows |
| ICICI-PDF | PDF | All right, no alarm | Clean | 16 of 17 (94%) | 60 of 60 | 0.67 s | **Fail** | Period end |
| ICICI-SCAN | PDF | All right, no alarm | Clean | 15 of 17 (88%) | 60 of 60 | 3.63 s | **Fail** | Period end, Descriptions 2 rows. Signs: `SCAN_AMOUNT_UNSURE` |
| ICICI-PNG | PNG | All right, no alarm | Clean | 16 of 17 (94%) | 24 of 24 | 1.24 s | **Fail** | Period end |
| ICICI-JPG | JPG | All right, no alarm | Clean | 16 of 17 (94%) | 24 of 24 | 1.17 s | **Fail** | Period end |
| ICICI-PHOTO-GOOD | JPG | All right, no alarm | False alarm | 6 of 17 (35%) | 19 of 24 | 1.24 s | **Fail** | IFSC, Period end, Salary rows, EMI rows, Transaction count, Total debits, Transaction dates 5 rows, Debit and credit amounts 5 rows, Running balance 5 rows, Descriptions 7 rows. Signs: `BALANCE_BREAK` `TOTALS_MISMATCH` `ROWS_UNREAD` |
| ICICI-PHOTO-POOR | JPG | All right, no alarm | Refused | – | – | 1.17 s | **Fail** | No transactions could be read from this file. Its layout is not supported yet. |
| ICICI-XLSX | XLSX | All right, no alarm | Clean | 16 of 17 (94%) | 60 of 60 | 0.02 s | **Fail** | Period end |
| ICICI-CSV | CSV | All right, no alarm | Clean | 16 of 17 (94%) | 60 of 60 | 0.01 s | **Fail** | Period end |
| ICICI-ALT-AMOUNT | PDF | Caught | Caught | 16 of 17 (94%) | 60 of 60 | 0.55 s | Pass | Period end. Signs: `BALANCE_BREAK` `TOTALS_MISMATCH` `PAY_CHANGED` |
| ICICI-ALT-BALANCES | PDF | Caught | Caught | 16 of 17 (94%) | 60 of 60 | 0.53 s | Pass | Period end. Signs: `TOTALS_MISMATCH` `PAY_CHANGED` |
| ICICI-ALT-ROW-GONE | PDF | Caught | Caught | 16 of 17 (94%) | 59 of 59 | 0.54 s | Pass | Period end. Signs: `TOTALS_MISMATCH` |
| ICICI-ALT-WHITE-BOX | PDF | Caught | Caught | 13 of 17 (76%) | 59 of 60 | 0.59 s | Pass | Period end, Total debits, Total credits, Debit and credit amounts 1 rows. Signs: `BALANCE_BREAK` `TOTALS_MISMATCH` `TEXT_OVERLAP` |
| ICICI-ALT-REBUILT | PDF | Caught | Missed | 16 of 17 (94%) | 60 of 60 | 0.54 s | **Fail** | Period end. Signs: `PAY_CHANGED` |
| ICICI-ALT-REBUILT-SCAN | PDF | Caught | Missed | 15 of 17 (88%) | 60 of 60 | 3.5 s | **Fail** | Period end, Descriptions 2 rows. Signs: `SCAN_AMOUNT_UNSURE` `PAY_CHANGED` |
| ICICI-ALT-PERIOD | PDF | Caught | Missed | 15 of 17 (88%) | 60 of 60 | 0.54 s | **Fail** | Period start, Period end |
| ICICI-ALT-PHOTO-AMOUNT | JPG | Caught | Caught | 16 of 17 (94%) | 24 of 24 | 1.18 s | Pass | Period end. Signs: `BALANCE_BREAK` `TOTALS_MISMATCH` `PAY_CHANGED` |
| ICICI-ALT-PHOTO-BALANCES | JPG | Caught | Caught | 16 of 17 (94%) | 24 of 24 | 1.3 s | Pass | Period end. Signs: `TOTALS_MISMATCH` `PAY_CHANGED` |
| ICICI-ALT-CSV | CSV | Caught | Missed | 16 of 17 (94%) | 60 of 60 | 0.01 s | **Fail** | Period end. Signs: `PAY_CHANGED` |

## Evidence

- Run at 23 Dec 2026, 17:25 IST. Windows, PHP 8.2.12, Poppler 26.09.0, Tesseract 5.5.6.20261219.
- Program code fingerprint: `2ddea0a6d3a66fb4257bd40834ae5423854e99b7b593caf1c3f6b44c15647d9c`
- Results with a fingerprint of every file: [tests/phase1-results-before.json](tests/phase1-results-before.json)
- To repeat: `php -d extension=gd -d extension=zip tests/phase1.php`. Excel fingerprints change on each run, because the file holds its creation time.
- Existing tests on the same code: 238 passed on SQLite, 239 on MariaDB, 0 failed.
