# Developer checklist

Plan agreed on 23 December 2026: keep PHP and MySQL for the pilot, India only. Tick a box only when its proof exists. "Owner" means YEEDI, not the developer.

## 1. Real statements: HDFC, SBI, ICICI

- [x] Measuring tool, register and evidence report (`php tests/validate.php --demo`)
- [x] Separate rates for bank, account ending, IFSC, date, amounts, balance and description; scan confidence
- [x] Federal Bank layout read correctly on one real file, outside this tool
- [ ] Owner: consent form checked by a lawyer
- [ ] Owner: agree the targets at the top of `tests/validate.php`
- [ ] Owner: 3 genuine files per bank, to find layout problems
- [ ] Fix each layout, with an invented copy and a test for each
- [ ] Owner: 30 genuine and 30 altered files per bank that the developer has not seen
- [ ] **Proof:** a report with "Target met" on every line for each bank

## 2. Scans and image checks

- [x] Scanned PDF, JPG and PNG through Tesseract; every scan goes to a reviewer
- [ ] Measure on real paper scans and phone photos, listed as their own cases
- [ ] Straighten and clean crooked or dark photos before reading
- [ ] Image checks: copied areas, repeated compression, uneven noise. Report them as reasons to look, never as proof
- [ ] **Proof:** scan results in the validation report, with false alarms measured on genuine scans

## 3. Fraud rules

- [x] Repeat file, future dates, duplicate rows, returned payments, difference from an earlier file
- [x] Salary that starts late, jumps or changes sender
- [x] Large credits just before the statement ends
- [x] Money that leaves and returns within 3 days
- [x] Cash deposits out of pattern, balance below zero, unusual descriptions
- [x] Balance raised for a few days: credits mostly paid out again within 7 days
- [ ] Round amounts out of pattern; unusual outgoing transfers
- [ ] Owner: set the limits in `src/Rules.php` with the lender
- [ ] **Proof:** each rule has a test and a measured false-alarm rate on genuine files

## 3b. Financial figures

- [x] Monthly balance, credits, debits, income, stability, salary, EMIs, loans, each with its method, on the case page and in the sealed report
- [ ] **Proof:** figures compared with hand-worked answers on real statements

## 4. Secure server

The guide and setup files are written ([SERVER.md](SERVER.md)) and passed a trial on a PC with invented data on 23 December 2026. They have not run on the real server, so nothing below is ticked.

- [ ] Owner: choose a server in India and a domain name
- [ ] HTTPS only; web root is `public/`; PHP runs under Apache or Nginx, not `php -S`
- [ ] MySQL user with only the rights it needs; database not reachable from the internet
- [ ] `config.php` readable by the web user only; `app_key` also kept in a separate safe place
- [x] Malware scan of each upload in the program, with tests (audit blocker 6). See [SERVER.md](SERVER.md#malware-scanner)
- [ ] Malware scan proven on the real server: `fintrust check-scanner` passes and its memory use is measured
- [x] Transaction descriptions encrypted, and removed after `description_days` (defect 15)
- [ ] Owner: a lawyer confirms how many days descriptions may be kept
- [ ] Last audit entry copied outside the database each day (defect 14)
- [ ] PDF programs run under an account no one else can watch (defect 16)
- [ ] Daily encrypted backup, `bin/purge.php` daily, alerts for errors and full disk
- [ ] All tests run on that server with its MySQL version
- [ ] **Proof:** a backup restored on a second machine, with a stored document opened

## 5. Outside review

- [ ] Owner: security test by an outside company, on the server from step 4
- [ ] Owner: legal review of consent, retention, the DPDP Act and customer contracts
- [ ] Fix the findings and have them tested again
- [ ] **Proof:** both final reports

## 6. Bank data

- [ ] Owner: ask a lawyer whether YEEDI or the lender can be an Account Aggregator data user
- [ ] Owner: agreement with a provider, and sandbox access
- [ ] Connector labelled "sandbox" until a live agreement exists
- [ ] **Proof:** the signed agreement, before any screen says "bank confirmed"

Start the conversations early, because contracts take longer than code.

## 7. Pilot

- [ ] Steps 1, 4 and 5 have their proof
- [ ] Owner: one lender, a written pilot agreement, and a person responsible on each side
- [ ] Lender's own check runs beside the program; the program alone decides no loan
- [ ] Record each disagreement, its cause and the time saved
- [ ] **Proof:** a pilot report with the measured results, including the misses
