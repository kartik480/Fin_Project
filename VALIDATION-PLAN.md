# Test protocol: real statements of HDFC Bank, State Bank of India and ICICI Bank

Final version, 25 December 2026, for program `v0.9.0`.

**Status: approved by the owner on 25 December 2026. Not started: start conditions 2 to 7 are open. No real statement has been measured.** Accuracy and fraud detection are not proven, and the program is not ready for production.

| Part | Content |
|---|---|
| [A](#a-start-conditions) | Start conditions |
| [B](#b-test-protocol) | Test protocol |
| [C](#c-data-handling) | Data handling |
| [D](#d-responsibilities) | Responsibilities |
| [E](#e-acceptance-criteria) | Acceptance criteria |
| [F](#f-decisions-and-approval) | Decisions and approval |

How to fill in the register: [validation/README.md](validation/README.md).

## A. Start conditions

No real file is copied to the test PC before **all** of these are confirmed in writing.

| # | Condition | Confirmed by | Today |
|---|---|---|---|
| 1 | This protocol approved, with its targets | Owner | **Done**, 25 December 2026 |
| 2 | Consent form checked by a lawyer | Owner | Open |
| 3 | Signed consent for each file | Collector | Open |
| 4 | Every disk of the test PC encrypted, **also `C:`**: the program uses the Windows temporary folder there | Owner | **Not confirmed.** Windows did not report protection on `C:` or `D:` of this PC |
| 5 | A separate Windows account for the test, with its own copy of the program. No other normal account can open that folder | Owner | Open |
| 6 | The developer, including AI tools, has no access to that account | Owner | Open |
| 7 | Persons named for part D | Owner | Open |

**About 5 and 6:** I work on this PC under your account and could technically open files there. Only a rule stops me, not a lock. A separate PC is best. A separate account is the smaller option, but an administrator can still get in.

To see the encryption state: Windows Settings, Privacy & security, **Device encryption**. If it is missing there, this PC may need another way; ask before installing anything.

## B. Test protocol

### Stages

| Stage | Files | Purpose | Next stage when |
|---|---|---|---|
| **1. First look** | **3 genuine statements of the first bank** | Find reading faults | All 3 pass part E, or each fault is fixed with your approval and all 3 run again |
| 2. Other banks | 3 genuine for each | The same | The same |
| 3. Judge | For each bank 30 genuine and 30 altered PDFs, not seen by the developer | The result that counts | Part E decides |
| 4. Scans, photos, Excel, CSV | Own groups, each with 30 and 30 | Decide whether to accept them | Part E decides |

Each bank passes or fails alone. **Three files can show faults. They cannot prove accuracy.**

### Stage 1: the three files

| Case | File | Shows |
|---|---|---|
| BANK-001 | Savings account, 3 months, PDF from net banking | Basic layout |
| BANK-002 | The same account, 6 to 12 months, many pages | Headings and sums over pages |
| BANK-003 | PDF sent by email, with a password | Second layout, reading with a password |

`BANK` is `HDFC`, `SBI` or `ICICI`. For case 001 also fetch the bank's own CSV or Excel of the same period, to check every row.

### Later genuine files

| Case | File |
|---|---|
| BANK-004 | Salary and at least one EMI |
| BANK-005 | Current or business account, long descriptions |
| BANK-006 | Overdraft, or a balance below zero |
| BANK-007 | A returned cheque or mandate |
| BANK-008 | Few transactions, or a month without any |
| BANK-009 | Excel or CSV download |
| BANK-010 and on | Other people, branches, years and account types. At most 2 files from one person |

Old binary `.xls` files are refused by design. Record them as "refused".

### Controlled altered files

Made from consented originals by the alterer. The developer learns the method only after the run. Use each about 4 times.

| Case | Change | Should be found by |
|---|---|---|
| BANK-A1 | One salary raised, nothing else | Balances |
| BANK-A2 | Salary raised, all later balances corrected | Printed totals, fonts |
| BANK-A3 | One debit row removed | Balances, count |
| BANK-A4 | One page removed | Page numbers, balances |
| BANK-A5 | A figure covered and retyped | Overlapping text |
| BANK-A6 | A picture placed over a figure | Picture check |
| BANK-A7 | Dates or period changed | Dates, period |
| BANK-A8 | Rebuilt completely, everything adds up | **Expected to be missed.** Never leave it out |

### Originals and anonymised copies

Anonymising edits and saves the PDF again, which is what the forgery checks look for. So:

- **Original files** measure everything.
- **Anonymised copies** measure reading only. Never count them for false alarms or forgery, and keep them in their own group.

### True figures

1. Checker 1 reads the figures **from the statement**, never from this program.
2. Checker 2 reads them again without seeing the first list. If they differ, both read again.
3. Both sign and date the list **before** the first run.
4. A mistake found later is corrected with who, when and why. The first value stays readable.

### Evidence sheet, one for each file

Kept only on the test PC.

| Figure | Checker 1 | Checker 2 | Agreed | Program | Equal? |
|---|---|---|---|---|---|
| Bank, last 4 digits, IFSC | | | | | |
| Period from, to | | | | | |
| Number of transactions | | | | | |
| Opening, closing | | | | | |
| Total debits, total credits | | | | | |
| Adds up: yes or no | | | | | |
| Salary rows, EMI rows | | | | | |

The runner fills in "Program" and "Equal?" from `figures.csv`, which the option `--values` writes. It is private, like the evidence sheet.

### Separate results

One register and one run for **each bank and document type**, for example `HDFC, PDF`. Save it as `validation/cases-HDFC-PDF.csv` and copy it to `cases.csv` for its run. Each run makes its own report, which already shows genuine and altered files apart. Never add groups together to reach a target.

| Group | Genuine | Altered |
|---|---|---|
| HDFC: PDF, scan, photo, Excel, CSV | Not measured | Not measured |
| SBI: PDF, scan, photo, Excel, CSV | Not measured | Not measured |
| ICICI: PDF, scan, photo, Excel, CSV | Not measured | Not measured |
| Anonymised copies, for each bank | Not measured | Not used |

### Run

On the test PC, in the test account:

```powershell
C:\xampp\php\php.exe tests\validate.php --demo
```

```powershell
C:\xampp\php\php.exe tests\validate.php --values
```

1. The first line uses invented files and shows that the tool works. It ends with misses, because the demo holds a complete rebuild.
2. The second measures the register. A password typed here is **visible on the screen**; nobody else should see it.
3. The report is in `validation/results/`. `report.html` and `results.json` have no names, account numbers or descriptions, but do have case codes and bank names. **`figures.csv` holds figures: never share it.**
4. Every case stays in the register, also refused and failed ones.
5. Time depends on the PC. Measure it again on the real server.

### When something fails

1. Write it in the fault list: case code, figure, kind of fault. No statement contents.
2. The developer proposes a fix, with an invented file that shows the same fault.
3. After your approval it becomes a new version. `v0.9.0` stays as it is.
4. All tests and all groups run again. A file used for fixing is no longer "unseen".

**Stop at once** if a file reaches a person or place that is not allowed, consent is withdrawn, or a file without consent is found. Tell the owner the same day.

## C. Data handling

| Step | Rule |
|---|---|
| Consent | Names the account owner, purpose (testing this program), altered copies, who may open the file, place, deletion date, and how to withdraw. If others are named in the statement, ask the lawyer how to treat them |
| Not allowed | Statements a lender already holds, unless a lawyer confirms a basis for this use |
| Receiving | By encrypted USB stick, or downloaded by the account owner on the test PC. No chat, email or online PDF tools |
| Naming | Case code only, such as `HDFC-001.pdf`. No names or account numbers |
| Place | Only `validation/files/` in the test account. Never in the website, `storage/`, Git or cloud folders such as OneDrive |
| Consent list | Links codes to people. Kept by the collector, apart from the files |
| Altered copies | Marked `altered` in the register. Never leave the test PC |
| Passwords | Told by voice or typed by the owner. Never written in the register |
| Sharing | Only `report.html`, `results.json` and the fault list, after the runner has looked through them |
| Backup | None for the statements. If lost, ask for them again |
| Deletion | On the consent date, or at once when consent is withdrawn: original, altered and anonymised copies, rows file, evidence sheet, `figures.csv`. Empty the recycle bin and the Windows temporary folder. Checker 1 deletes, checker 2 confirms, both note the date |
| What stays | Reports and fault list |

The program works on a throwaway copy with a random key and deletes it at the end. If the PC stops during a run, delete folders starting with `ft` in the Windows temporary folder.

## D. Responsibilities

| Role | Does | May open statements | Name |
|---|---|---|---|
| Owner | Approves protocol, targets, consent form, fixes and the final result | No need | You |
| Collector | Consent, receiving, consent list | Yes | To be named |
| Checker 1 | True figures, deletion | Yes | To be named |
| Checker 2 | Second reading, confirms deletion | Yes | To be named |
| Alterer | Makes altered files, keeps the methods secret until after the run | Yes | To be named |
| Runner | Runs the tool, fills in the evidence sheets, checks reports before sharing | Yes | To be named |
| Developer | Fixes faults from the report and fault list | **No** | Me |

**Smallest team: three people besides the developer.** Checker 1 can also be the collector, and checker 2 the runner. The alterer should do nothing else. Everyone signs that they keep the data secret.

## E. Acceptance criteria

Fixed before the first run and not changed afterwards.

### Stage 1, for each of the 3 files

| Check | Must be |
|---|---|
| Count, opening, closing, total debits, total credits | All exact, to the paisa |
| Bank, last 4 digits, period | Right |
| IFSC, salary and EMI rows | Recorded; a fault goes to the list |
| Rows, where the bank's own CSV or Excel exists | All dates, debits, credits and balances exact |
| "Adds up" | Judged correctly |
| False alarm | None |
| Refused | None |

Result: "ready for stage 3" or "faults found". **Never "accurate" or "proven".**

### Stage 3, for each bank and document type

| Measure | Target | With 30 files this means |
|---|---|---|
| Genuine files with count, opening, closing and both totals exact | 100% | 30 of 30 |
| Rows with date, debit, credit and balance exact | at least 99.9% | At most 1 wrong row in 1,000 |
| "Adds up" judged correctly | 100% | All 60 files |
| Genuine files with a false alarm (false positives) | at most 5% | At most 1 |
| Altered files caught | at least 90% | At least 27 |
| Genuine files refused | at most 5% | At most 1 |
| Time, PDF | half within 3 s, 95% within 10 s | Proposed. The tool shows the time but gives no verdict |

- **Accepted:** every target met, with at least 30 genuine and 30 altered unseen files.
- **Not accepted:** any target missed. The program may still help a person for that bank, but no accuracy may be claimed.
- **Not measured:** too few files. Say exactly that.

About 4 of 30 altered files are complete rebuilds (A8), which are expected to be missed. At most 3 misses are allowed, so **the 90% target may well fail**. Report caught files for each method as well. Do not lower the target afterwards.

**What may be said after a pass:** "On 30 genuine and 30 altered [bank] PDFs, version X met these targets", with the 95% range. Even 30 of 30 still allows a true error rate of about 11%. Never say that fraud detection is proven, or that a statement is genuine.

A pass here is one condition for production. The real server, an outside security test, legal checks and the pilot remain.

## F. Decisions and approval

1. **First bank?** Open. I recommend the bank your first lender sees most. If you do not know yet: HDFC.
2. **Original files with consent, as well as anonymised ones?** Approved with this protocol. Each file still needs its own signed consent.
3. **Are the targets in part E accepted?** Approved with this protocol. They no longer change.
4. **The option `--values` in `tests/validate.php`:** approved and added on 25 December 2026. The website code is the same as in `v0.9.0`; copy the program from the newest commit, because the tag does not have the option.
5. **Who takes the roles in part D, and which PC is used?** Open.

| Approved by | Date | Changes |
|---|---|---|
| Owner | 25 December 2026 | None. Decision 4 approved the same day. Decisions 1 and 5 are still open |
