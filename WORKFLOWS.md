# Workflows: what is built and what is not

Checked against the code on 22 December 2026. Update a row in the same change that alters it.

**Built**: works, with tests. **Partly**: some steps work. **Needs a partner**: a contract with an authorised provider comes first. **Not built**: no code.
Nothing here is production-approved: there has been no independent security test, legal review or bank pilot, and only one real bank layout (Federal Bank, one file) has been compared.

## Status of the 18 workflows

| # | Workflow | Status | Works today | Missing |
|---|---|---|---|---|
| 1 | Customer onboarding | Partly | Organisation and first admin from the command line; users, roles, two-step sign-in, API keys on screen | Registration, document collection, approval stages, plans, branches, sandbox |
| 2 | Login and division | Partly | Password, two-step sign-in, roles, separation between organisations | SSO, division and country choice, branches, subscription check |
| 3 | Service selection | Partly | Bank statement checks, PDF editing signs | Every other service; most need a partner |
| 4 | Request creation | Partly | Customer reference, legal basis, consent record, unique reference, audit entry | Service and customer type, purpose, price estimate, priority, queue |
| 5 | Document collection | Partly | PDF, CSV and Excel (.xlsx), scans and photos (JPG, PNG), size and type checks, password, SHA-256, repeat-file flag, encryption, API upload, malware scan (needs ClamAV on the server) | Old .xls files, bulk upload, outside sources |
| 6 | Document processing | Partly | Bank name, column layout, dates, amounts, page and line of each row | OCR, language and document type; real bank layouts untested except Federal Bank |
| 7 | PDF forensics | Partly | Repeat saves, editing software, later changes, overlapping, hidden and covered text, pictures over figures, amount fonts, page sizes, missing pages, scripts, attachments, signature match; severity, confidence, page and position | Image editing, certificate trust; rule ID and engine version |
| 8 | Transaction analysis | Partly | Every balance in order, printed totals, monthly figures, average daily balance, salary, EMI, cash, returns, UPI merchant types, duplicates, income without loans and transfers | Account holder name, recurring payments, income stability, unusual transactions |
| 9 | Outside sources | Needs a partner | These checks always show "not checked". PAN, GSTIN and IFSC numbers: format only; official check needs a partner | Every connector |
| 10 | Fraud and risk engines | Partly | Fixed rules for repeat files, the same transactions under another customer, the printed period, future dates, duplicate rows, returned payments, differences from an earlier file, and [payment patterns](FRAUD-RULES.md): negative balance, cash, round trips, sudden credits, salary changes, descriptions | Risk levels and policy, machine learning, identity and AML engines |
| 11 | Decision engine | Partly | 12 separate results; passed or sent to review | Fraud investigation route, AML result |
| 12 | Maker-checker | Partly | Accept, reject, return for information, reply, escalate to an admin; reason required; full history; nobody decides a case they uploaded, replied to or escalated | Assignment, corrections, maker recommendation |
| 13 | Reports | Partly | PDF file, print view, JSON, transactions CSV, versions, seal, public check page | Excel, risk level, Global template |
| 14 | Delivery | Partly | Dashboard, download, REST API, PHP client for the core banking system | Signed webhooks, notifications |
| 15 | Billing | Not built | | Everything; prices are not decided |
| 16 | Compliance and audit | Partly | Organisation separation, roles, consent record, encryption, masking, linked audit log, timed deletion of documents | Legal hold, country residency, incident management |
| 17 | Country packs | Not built | | Everything |
| 18 | Command center | Not built | Each organisation has its own dashboard | Everything across organisations |

## Main flow, as built

```mermaid
flowchart TD
  A[Sign in: password, then code if on] --> B[Upload PDF, CSV or Excel with legal basis and consent record]
  API[API call with key and Idempotency-Key] --> B
  B --> C{Readable statement?}
  C -- no --> X[Refused with a reason, nothing saved]
  C -- yes --> D[Read rows and recalculate every balance]
  D --> E[Check PDF structure and repeat files]
  E --> F[Encrypt the file; save case, rows, findings, audit entry and sealed report]
  F --> G{review_all switched off, and a PDF with no warning?}
  G -- yes --> H[Completed]
  G -- no --> I[Pending review]
  I --> J{Step by someone other than the uploader}
  J -- return --> M[Info requested]
  M -- uploader replies --> I
  J -- escalate --> N[Escalated]
  N --> O{Decision by another admin}
  O -- accept --> K
  O -- reject --> L
  J -- accept --> K[Accepted, new report version]
  J -- reject --> L[Rejected, new report version]
```

Checks finish during the request, so there are no queued or running states. The states are `completed`, `pending_review`, `info_requested`, `escalated`, `accepted` and `rejected`. The last two are final.

## Screen, API and database map

| Step | Screen | API | Writes | Who |
|---|---|---|---|---|
| Sign in | `/login`, `/login/code` | | `login_attempts`, `recovery_codes`, `audit_events` | Everyone |
| Submit | `/app/new` | `POST /api/v1/india/bank-statements` | `verifications`, `statement_transactions`, `findings`, `reports`, `audit_events` | Admin, officer, API key |
| Read | `/app/verifications/REF` | `GET /api/v1/india/bank-statements/REF` | `audit_events` | All roles, API key |
| Decide, return, escalate | `/app/review`, then the case | | `verifications`, `reviews`, `findings`, `reports`, `audit_events` | Admin, reviewer |
| Reply | `/app`, then the case | | Same as Decide | Uploader; for API cases, admin or officer |
| Report | `/app/verifications/REF/report` | | `audit_events` | All roles |
| Number check | `/app/number-check` | | `audit_events` (type and result, never the number) | All roles |
| Manage | `/app/users`, `/app/api-keys` | | `users`, `api_keys`, `audit_events` | Admin |
| Delete old files | `bin/purge.php` | | `verifications`, `audit_events` | Server |

Submit and Decide each run in one database transaction. If any part fails, nothing is saved, and a file stored during Submit is removed. Every read of customer data is limited by `tenant_id`; the public report check instead needs the reference and its code.

## Document forensics specification

Status of each section of the forensics specification. Only bank statements (PDF with text, CSV or .xlsx) are accepted today.

| # | Section | Status | Works today | Missing |
|---|---|---|---|---|
| 2 | Document types | Partly | Bank statements, also as scans, JPG and PNG | The other 24 types; TIFF |
| 3 | PDF forensics | Partly | SHA-256, metadata, dates, software, repeat saves, amount fonts, overlapping, hidden and covered text, pictures over figures, page sizes, missing or moved pages, scripts, attachments, repeat files | Object structure, spacing, OCR comparison, issuer templates |
| 4 | Image forensics | Not built | | Everything; needs image software and labelled test images |
| 5 | Statement changes | Partly | Every balance, totals, duplicates, order, row-by-row comparison with an earlier file | Holder name, branch, bank or Account Aggregator data |
| 6 | KYC documents | Not built | | Everything; Aadhaar needs a permitted UIDAI route |
| 7 | Digital signatures | Partly | Signed bytes checked by cryptography, later additions, signer and issuer named | Trusted issuers, revocation, timestamps, kinds of permitted change |
| 8 | Official sources | Needs a partner | Always "not checked" | Every connector |
| 9 | Change tracking | Partly | Original kept encrypted, SHA-256, transactions compared with the last different file for the same customer reference and account | Text, page and image comparison; side-by-side report |
| 10 | Severity | Partly | Critical (signed content changed), high, medium, low; separate results; any failure goes to review | Informational level, evidence completeness |
| 11 | Evidence | Partly | Page, position, value, reason, confidence; page images with numbered boxes, and the same page without them; evidence ID and reason code | Images for files with a password |
| 12 | Final statuses | Partly | 7 of 11: modification confirmed, digital signature invalid, tampering suspected, financial data mismatch, review required, unable to verify, no anomalies detected | Integrity checks passed (needs trusted certificates); source verified, source unavailable and identity mismatch (need providers) |
| 13 | PDF report | Partly | PDF file made from the sealed snapshot, with hash, findings, decision, check code and page numbers; print view; check page | QR code, own digital signature, evidence images inside the PDF |
| 14 | Security | Partly | Roles, two-step sign-in, encryption, masking, consent, audit log, maker-checker, malware scan (needs ClamAV on the server) | Processing sandbox, legal review |
| 16 | Accuracy testing | Partly | 27 altered and 2 original invented files, in `tests/audit.php`; `tests/validate.php` measures accuracy, false alarms and time on listed statements | Results on real statements; needs authorised genuine and altered files |

Limits of the PDF checks:

- The final status is one headline, chosen by reason code in `Verification::FINAL`; the worst match wins. It is not the reviewer's decision. Cases saved before 23 December 2026 have none.
- A finding is a reason to look, not proof. A careful edit can leave no trace.
- Evidence images are drawn from the stored file when opened and are not saved. They stop when the file is deleted under the retention period, and are not part of the sealed report.
- White text is not flagged, because many banks print white headings on a dark band.
- The font check needs at least 20 amounts printed separately from the date and description.
- A signature is never called valid yet, because the signer's certificate is not checked against a trusted issuer.
- The comparison needs the same customer reference and account ending, and overlapping dates.

## Report as a PDF file

**Download PDF** on the report page. `src/ReportPdf.php` draws it from the saved snapshot only, so one report version always gives the same file, and every download is in the audit log.

- Each version has its own report ID: the case reference and `-V` with the version number. The ID, the time it was made, and the confidence of each finding are inside the seal. Reports sealed before 23 December 2026 do not have an ID and are drawn as they were.
- If the saved report no longer matches its seal, no PDF is made.
- The PDF leaves out "Prepared for", because the organisation's name is not in the snapshot.
- `₹` is written as `Rs.`. Text in Indian or other scripts is replaced by a marker such as `[Telugu text, 7 characters: see the online report]`, with a note at the top. The **Print** button shows that text in full.
- The PDF has no digital signature. The check code is what proves it was not edited.

## Scans and photos

`src/Scan.php` draws the pages with Poppler, reads words with Tesseract and passes them to the same row reader as a PDF.

- Every scan goes to review. The finding gives the lowest and average confidence.
- Amounts read below 80% confidence are listed by page. 80% is a starting value, not measured on real scans.
- Figures are used exactly as read. A line whose date or amounts cannot be read is reported as unread.
- The picture is not checked for editing; the report says "not checked".
- Pages are drawn at 200 dots per inch. On pictures of three invented samples at 150, 200 and 300 dpi, 374 of 375 rows were read exactly, none wrongly, and 1 was reported as unread. Real paper scans will read worse.
- Limits: 20 pages, 60 megapixels for a photo, English text only. Many phone photos are too unclear: when more than 1 line in 10 is unread, the file is refused and the message says how to send a better one.

## Address, employment and income report

Built from the demonstration specification YFAI-EMP-DEMO-007. Open a case and choose **Income report**.

- **Works:** compares a declared salary with the credits in that statement. A credit counts when its description mentions salary, or contains the first uncommon word of the employer's name.
- **Shown, not counted:** regular monthly credits from one payer when neither "salary" nor the employer's name is in the description. They may be salary, rent or a client.
- **Results:** `indicative_only` (within 5%, at least 3 months, no month missing), `differs` or `inconclusive`. It never says verified.
- **Always "not checked":** employer registration, employment, salary slip, tenure, address document and address visit. Each needs a source, a document or separate consent.
- **Not saved:** the declared details stay on the page only, so the report has no check code. Saving them needs a new table.

## Number check

`/app/number-check` tests a PAN, GSTIN or IFSC: **format only; official check needs a partner**. It changes no bank statement result, and "Identity consistency" stays "not checked".

- The number is used for one request only. It is never saved or logged; the page shows its last 4 characters, and none when the length is wrong.
- 12 digits are refused as a possible Aadhaar number. Nothing is saved, not even an audit entry.

| Rule | Source |
|---|---|
| PAN: parts and the ten holder types | [Income Tax Department](https://wm.incometaxindia.gov.in/w/how-pan-is-formed-and-how-it-gets-its-unique-identity-). Its last letter is not tested |
| GSTIN: state code, PAN, two entity characters, one check character | [CGST Rules, rule 10](https://taxinformation.cbic.gov.in/content/html/tax_repository/gst/rules/cgst_rules/active/chapter3/rule10_v1.00.html) |
| GSTIN: state codes | [The GST portal's registration list](https://reg.gst.gov.in/master/states). Old codes 25 and 28 are not on it and are refused |
| GSTIN: check character formula | **No official source found.** Luhn mod 36, as in [python-stdnum](https://arthurdejong.org/python-stdnum/doc/stdnum.in_.gstin). It matched all 219 GSTINs on [Airtel's page](https://www.airtel.in/gst-registration) on 24 December 2026 |
| GSTIN: character 13 any letter or digit, character 14 "Z" | **Not confirmed officially.** All 219 had "Z". Numbers for tax deductors, UN bodies and businesses outside India can differ and may show as wrong |
| IFSC: 4 letters, 0, 6 characters | [Reserve Bank of India, NEFT questions](https://www.rbi.org.in/scripts/FAQView.aspx?Id=60). Bank names come from our own list of 15 |

## UPI transaction types

When a UPI description ends in `/` and four digits, those digits are read as a merchant category code. The types are food, groceries, travel, fuel, shopping, bills, health, education, entertainment and financial_services. The code lists are in `src/Analyzer.php`.

- The type is read from the description text only. Nobody has confirmed it, and the code shows the kind of shop, not what was bought.
- `0000` becomes `upi_no_merchant_in` or `upi_no_merchant_out`. Its meaning is not confirmed by the bank, so it must not be read as "a person".
- Salary, EMI, loan, refund, cheque return, cash, charge and interest rules come first.
- A missing, unknown or split code stays `other_debit` or `other_credit`.
- The pattern was seen on Federal Bank statements. Another bank could end a UPI row in four digits that mean something else.
- Types do not change balances, findings or the income figure. Cases saved earlier keep their old types.

## Decisions that differ from the specification

| Specification | Here | Why |
|---|---|---|
| React, NestJS, Python, PostgreSQL, Kafka, Kubernetes | PHP and MySQL | Fixed for this project; same stack as the existing core banking system |
| 156 tables | 13 tables | A table is added when a working feature needs it |
| Background jobs | Checks run in the request | Text PDFs finish quickly; add a queue with OCR or bulk upload |
| Two divisions | India only | Global has no country ready to offer |
