# Test plan: real statements of HDFC Bank, State Bank of India and ICICI Bank

Written on 25 December 2026 for program version `v0.9.0`. **Status: waiting for approval and for files. No real statement has been measured,** and `validation/files/` is empty.

How to fill in the register is in [validation/README.md](validation/README.md). This file says **which** files, **how many**, **who** does what, and **when a bank has passed**.

## One point to decide first: original or anonymised

Anonymising a PDF means editing it and saving it again. That is exactly what the forgery checks look for, so an anonymised PDF can raise false alarms or hide real ones. One kind of file cannot answer both questions.

| Set | File | Measures | Who may open it |
|---|---|---|---|
| **O: original** | Unchanged download, with written consent | Everything: figures, false alarms, forgery checks, time | Only your checker, on one encrypted PC. The program reads it; the developer does not |
| **A: anonymised** | Names, numbers and descriptions replaced | Figures and layout only. **Never** false alarms or forgery | Your checker, and the developer when a layout must be fixed |

**I recommend both.** With set A alone, false positives on real PDFs stay unmeasured, and the report must say so. When only the layout is needed, `mask-statement.bat` makes a masked text; a person must read it before sharing it.

## Stages

| Stage | Files | Purpose | Ends when |
|---|---|---|---|
| 1. Look | 3 genuine for each bank: **9** | Find layout faults | Each file is read exactly, or its fault is written down |
| 2. Fix | The same 9 | Fix each fault, with an invented copy and a test | The 9 are read exactly, and all older tests still pass |
| 3. Judge | 30 genuine and 30 altered for each bank: **180**, not seen by the developer | The result that counts | Every target is met, or the bank is not accepted |
| 4. Scans and photos | 10 printed and scanned, 10 photographed, for each bank: **60** | Judged apart from PDFs | Decide whether to accept scans in the pilot |

**A bank can pass alone.** Start with the bank your first lender sees most. Stage 1 with one bank needs only 3 files.

A pass on 30 files still allows a true error rate of about 11%. The report must say this too.

## Test cases for each bank

Use the bank's code in place of `BANK`: `HDFC`, `SBI` or `ICICI`. Give each file its own number.

### Genuine

| Case | File | Shows |
|---|---|---|
| BANK-001 | Savings account, 3 months, PDF from net banking **(stage 1)** | Basic layout |
| BANK-002 | The same account, 6 to 12 months and many pages **(stage 1)** | Headings and sums over pages |
| BANK-003 | PDF sent by email, with a password **(stage 1)** | A second layout; reading with a password |
| BANK-004 | Salary and at least one EMI | Salary and EMI rows |
| BANK-005 | Current or business account | Long descriptions, many rows |
| BANK-006 | Overdraft, or a balance below zero | Minus signs and Dr/Cr |
| BANK-007 | A returned cheque or mandate | Returns, reversals |
| BANK-008 | Few transactions, or a month without any | Period check |
| BANK-009 | Excel or CSV download of case 001 | Second format, and the true rows for case 001 |
| BANK-010 to 030 | Other people, branches, years and account types | Variety. No more than 2 files from one person |

Old binary `.xls` files are refused by the program. That is expected; write it down as "refused".

### Altered

Made from set O by someone other than the developer, who is not told the method until after the run. Each is used about 4 times.

| Case | Change | Should be found by |
|---|---|---|
| BANK-A1 | One salary raised, nothing else | Balances |
| BANK-A2 | Salary raised, all later balances corrected | Printed totals, fonts |
| BANK-A3 | One debit row removed | Balances, count |
| BANK-A4 | One page removed | Page numbers, balances |
| BANK-A5 | A figure covered and retyped | Overlapping text |
| BANK-A6 | A picture placed over a figure | Picture check |
| BANK-A7 | Dates or period changed | Dates, period |
| BANK-A8 | Rebuilt completely, everything adds up | **Expected to be missed.** Count it honestly |

Case A8 cannot be caught from the file alone. If it is a fair share of the set, "altered files caught" may stay below 90%. **Do not leave it out to improve the number.**

## True figures

1. A person reads the figures **from the statement**, never from this program.
2. A second person checks count, opening, closing and both totals. If they differ, both read again.
3. For row checks, use the bank's own CSV or Excel of the same account and period.
4. Everything is written before the first run and not changed afterwards. A mistake in the true figures is corrected with a note of who, when and why.

## What is measured, and the targets

The tool measures all of this today. **Please approve or change the targets now.** They must not change after a result is seen.

| You asked for | Measure | Proposed target |
|---|---|---|
| Accuracy | Genuine files with count, opening, closing and both totals exact | 100% |
| Accuracy | Rows with date, debit, credit and balance exact | at least 99.9% |
| Accuracy | Bank, last 4 digits, IFSC, period, salary, EMI, description | Shown, no target |
| Reconciliation | "Adds up" or "does not add up" judged correctly | 100% |
| False positives | Genuine files with a false alarm | at most 5% |
| False negatives | Altered files caught | at least 90% |
| Readability | Genuine files refused | at most 5% |
| Processing time | Time for each file | No target yet. Proposed: half within 3 seconds, 95% within 10 seconds, scans apart |

Fraud-rule warnings such as "large credit before the end" are counted apart. They describe payments, not a reading fault.

Time depends on the machine, so it is measured again on the real server.

## Who does what

| Role | Work | Who |
|---|---|---|
| Owner | Approves this plan, targets and the consent form | You |
| Collector | Gets consent, saves files on the encrypted PC, keeps the consent list | You name a person |
| Two checkers | Read the true figures | Two people, not the developer |
| Alterer | Makes the altered copies | One person, not the developer |
| Runner | Runs the tool and passes on the report | You or a checker |
| Developer | Fixes faults from the report and set A. Opens no set O file | Me |

## Consent and storage

Written consent must name: the account owner, the purpose (testing the program), making altered copies, who may open the file, where it is kept, the deletion date, and how to withdraw. A lawyer should check the form. Customers' statements that a lender already holds are **not** covered by this.

- One PC with disk encryption switched on. **I could not confirm that this PC has it**; the check needs administrator rights.
- No chat, email or online PDF tools. No statement goes into Git: `validation/` is excluded except its instructions.
- On the deletion date: remove the file, its altered copies and its backups, and note the date. The report stays, because it holds no names, account numbers or descriptions.

## Run and report

```powershell
C:\xampp\php\php.exe tests\validate.php
```

It checks the register first and lists what is missing. The report is saved in `validation/results/`. Every case stays in the register, also refused and failed ones. Each report carries a fingerprint of the program code, so any code change needs a new run.

If a target is missed: write the fault down, fix it with an invented copy and a test, run everything again. Files used for fixing no longer count as unseen, so stage 3 then needs new ones.

## State of the tool, 25 December 2026

| Check | Result |
|---|---|
| `tests/validate.php --demo`, invented files | Runs: 2 of 2 genuine read exactly, 7 of 8 altered caught. The miss is the complete rebuild |
| `tests/validate.php`, real register | "cases.csv has no cases" |
| Invented statements in the three banks' style | [PHASE1-REPORT.md](PHASE1-REPORT.md). No evidence for real files |

## Decisions needed

1. Original files with consent as well as anonymised ones?
2. Are the targets accepted?
3. Which bank first?
4. Who are the collector, the two checkers and the alterer?
