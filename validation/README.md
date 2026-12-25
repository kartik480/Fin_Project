# Real bank statement validation

Measures how well the program reads real statements and catches altered ones. Only results from here count as evidence for a bank. Everything in this folder except the instructions stays out of the repository.

## Before you start

- Get written consent from each account owner. It must cover testing, making altered copies, and the date the file will be deleted.
- Use an encrypted, password-protected computer. Do not send statements by chat or email, and do not use online PDF tools.
- Decide the targets first. They are at the top of `tests/validate.php`. The current ones are proposals; change them before a run, never after seeing results.

## Add a statement

1. Copy `cases.example.csv` to `cases.csv`. Remove the two example lines.
2. Put the statement in `validation/files/`. Use the original download, not a copy saved by another program.
3. Add one line to `cases.csv`:

| Column | What to write |
|---|---|
| `id` | A short code such as `HDFC-001`. Never an account number or a name |
| `bank` | Bank name, spelled the same way each time |
| `kind` | `genuine` or `altered` |
| `file` | File name in `validation/files/` |
| `locked` | `yes` if it has a password. You type it during the run; it is not saved |
| `consent` | Number of the consent record |
| `checked_by` | Initials of the person who read the figures |
| `transactions`, `opening`, `closing`, `debits`, `credits` | Read these **from the statement itself**. Leave `opening` empty if it is not printed |
| `adds_up` | `yes` if the figures a person sees are consistent, otherwise `no` |
| `change` | For altered files: what was changed |
| `rows_file` | Optional: the same statement downloaded from the bank as CSV or .xlsx, in `validation/files/`. It allows a check of every row |
| `bank_shown` | Optional: the bank the statement names, in full, such as `HDFC Bank`, `State Bank of India` or `ICICI Bank` |
| `account_last4` | Optional: only the last 4 digits of the account number, never the whole number |
| `ifsc_shown` | Optional: the IFSC printed on the statement |
| `period_from`, `period_to` | Optional: the period **printed** on the statement, such as `01/04/2026` |
| `salary_rows` | Optional: numbers of the salary transactions, counted from 1 at the top, such as `1 21 41`. `none` if there are none |
| `emi_rows` | Optional: the same for loan instalments |

The last seven columns may be left out, or only the last four, so an older register still works. An empty cell means "not measured". Excel removes zeros at the front of a number, so format `account_last4` as text.

**Never copy the figures from this program's own result.** That would only compare the program with itself. For an altered file, write the figures as the altered page shows them, and add up `debits` and `credits` yourself.

## Make altered files

Someone who did not write the program should make them, from consented statements, without telling the developer how. Mix the methods: one amount, one amount with its balances, a removed row or page, a covered figure, a picture over a figure, changed dates, a full rebuild, and a print that is scanned again. Never use or share them outside this test.

## Run it

```
C:\xampp\php\php.exe tests\validate.php --demo
C:\xampp\php\php.exe tests\validate.php
```

The first uses invented files, to try the tool. `php -d extension=gd -d extension=zip tests/phase1.php` runs a larger invented set in the style of HDFC, SBI and ICICI, in every format. The second uses your register. Each run makes a folder in `validation/results/` with `report.html` and `results.json`. Without `--values`, they hold case codes, file fingerprints and results, but no names, account numbers or descriptions.

### See the values the program read

```
C:\xampp\php\php.exe tests\validate.php --values
```

This also writes `figures.csv` in the same folder: your true value, the value the program read, and `yes` or `no` for equal. It covers the figures of the whole statement, not each row. **It is private:** it holds balances and totals. Keep it on the test PC, do not share it, and delete it with the statements. Excel hides zeros at the front of the last 4 digits.

## What is measured

| Measure | Proposed target |
|---|---|
| Genuine files with count, opening, closing and both totals all exact | 100% |
| Rows with date, debit, credit and balance all exact | at least 99.9% |
| Adding-up judged correctly, genuine and altered | 100% |
| Genuine files with a false alarm | at most 5% |
| Altered files caught | at least 90% |
| Genuine files that could not be read | at most 5% |

For every case the report shows its format, pass or fail, and how many checks are right. The report also shows each field on its own, without a target: bank, last 4 account digits, IFSC, period, salary rows, EMI rows, number of transactions, opening, closing, both totals, and for each row its date, debit and credit, balance and description. Rows are measured only for cases with a `rows_file`. A bank may word a description differently in its CSV than in its PDF, so look at the file before calling a low description rate a reading fault. For scans, the report shows the text reader's confidence.

The IFSC is read only for banks the program knows, and only when it is in the statement's heading.

A pass also needs 30 genuine and 30 altered files of that bank. Thirty clean files out of 30 still leaves room for a true error rate of about 11%, so more files give stronger evidence.

## Rules that keep the result honest

- Keep every case in the register, also the ones that fail.
- Split the files: fix the program with one part, and judge it with files the developer has not seen. After fixing on a file, it no longer counts as unseen.
- Run again after every program change. The report records a fingerprint of the code.
- Delete the statements on the date the consent says.
