# Platform plan: from statement checks to a verification platform

Written on 25 December 2026, after reading the whole project. **This is a plan. No program code, setting or table was changed.**

## Execution status

Direction approved on 25 December 2026. The step numbers here are those of the approval, not of the roadmap in part H. Changes are recorded in [CHANGELOG.md](CHANGELOG.md).

| Step | Task | Status |
|---|---|---|
| 1 | Release tag `v0.9.0` | Completed, on this PC. Not pushed |
| 1 | MySQL backup, restored and compared | Completed |
| 1 | Current version documented | Completed: [CHANGELOG.md](CHANGELOG.md) |
| 1 | Uploaded files and `app_key` in the backup; full recovery tried on this PC | Completed: [RECOVERY.md](RECOVERY.md) |
| 1 | Key in a password manager; backup on an encrypted external disk | Pending: owner |
| 1 | GitHub audit | Completed: [CHANGELOG.md](CHANGELOG.md). Making it private: pending, owner |
| 2 | Test protocol, data handling, responsibilities, acceptance criteria | **Approved** on 25 December 2026: [VALIDATION-PLAN.md](VALIDATION-PLAN.md) |
| 2 | Accuracy, reconciliation, false positives, time on real files | **Blocked:** no consent, confirmed disk encryption, access limits or real files |
| 3 | Server guide and setup files | Written: [SERVER.md](SERVER.md). **Untested** on a real server |
| 3 | Server, domain, HTTPS, firewall, monitoring | Blocked: hosting account and domain |
| 4 | Lender tenant, branches, roles, access limits | Pending. Not started. Waits for your separate go-ahead |
| 5 | Test checklist, API guide, demonstration, open risks | Pending |

**Bank account verification, India and international:** inspected and planned in [BANK-ACCOUNT-PLAN.md](BANK-ACCOUNT-PLAN.md). India first, approved on 25 December 2026. Blocks 1 to 4 (levels, consent, review, seal, India rules, bank list import, name matching, worker, Cashfree adapter, pages, bulk upload) are built and tested on invented data. Format rules for 34 other countries exist, switched off. No API or PDF report yet, and no real provider was ever called.

**Approved decisions**

- PHP and MySQL stay. All working modules stay.
- A DSA uploads into the assigned lender's tenant, and sees only the permitted status and information.
- YEEDI staff have no routine access to customer documents or figures. An exception needs approval, a time limit and an audit entry that cannot be changed unnoticed.
- India-based hosting. First pilot with one NBFC or FinTech.
- Penny drop, bank API and Account Aggregator stay three separate methods.
- Consent, provider authorisation and the compliance controls that apply are mandatory.

## Short answer

- **Keep the program.** PHP and MySQL can carry this plan. The statement checks, sign-in, audit log and reports can all be reused.
- **The product today is one module of your ten phases:** bank statement checks for separate organisations. It has not been measured on real statements of HDFC, SBI or ICICI, and it does not run on a real server.
- **Three things no code can solve:** real consented statements, contracts with data providers, and an outside security test.
- **Recommended first block:** an organisation base (YEEDI admin, branches, own cases only). Every later portal needs it, and it needs no partner.

Status words: **Done** = works, with tests on invented data. **Partly** = some of it. **Partner** = needs a contract first. **None** = no code.

## Six points in the specification to change or know

| # | Point | Why | What I propose |
|---|---|---|---|
| 1 | **A DSA portal that keeps customers' statements** | In digital lending, a lender must make sure its service providers store only "basic minimal data" such as name, address and contact details, and that data stays in India ([RBI Digital Lending Directions 2025](https://rbi.org.in/Scripts/NotificationUser.aspx?Id=12848), para 13). A DSA is likely such a provider; a lawyer must confirm | The DSA uploads **into the lender's account**. The DSA then sees status and what is missing, not the statement or its results, unless the lender allows it |
| 2 | **YEEDI receiving Account Aggregator data** | A receiver must be "registered with and regulated by any financial sector regulator" ([RBI Account Aggregator Directions, November 2025](https://rbi.org.in/Scripts/BS_ViewMasDirections.aspx?id=12936)) | The lender is the receiver. YEEDI only supplies software to it. A lawyer must confirm |
| 3 | **Aadhaar checks for many customers** | UIDAI's form says no one may do offline verification on behalf of another entity ([UIDAI application form](https://uidai.gov.in/images/ApplicationFormandTC.pdf), seen in a search result only) | Leave Aadhaar out. Each lender uses its own permitted route |
| 4 | **"Do not make a lawyer's approval a dependency"** | Agreed for building with invented data. Not possible for real customer data or live provider connections | Build first, switch on later. Each module has a switch that stays off until its contract is recorded |
| 5 | **The name "AI"** | The program has fixed rules and text recognition. It has no AI model that judges documents | Do not advertise AI decisions. Rules are also easier to explain to a lender |
| 6 | **"Verify" and "trusted"** | A rebuilt fake statement that adds up cannot be caught from the file | Keep integrity, consistency and bank confirmation apart, as now |

## A. Current architecture

```mermaid
flowchart LR
  W[Browser] --> I[public/index.php]
  C[Core banking system] --> I
  I --> R[routes.php: 18 public, 29 app, 2 API routes]
  R --> A[Auth: roles, two-step, API keys]
  R --> V[Verification: one case from upload to report]
  V --> M[Malware scan: ClamAV]
  V --> S[Statement, Xlsx, Scan: read]
  V --> K[Analyzer, Figures, Rules, Income, Forensics: check]
  V --> P[ReportPdf: sealed report]
  V --> D[(MySQL: 13 tables)]
  V --> F[(Encrypted files)]
```

| Part | Today |
|---|---|
| Program | Plain PHP 8.1+, no framework or packages. About 2,800 lines in `src/` |
| Outside programs | Poppler, Tesseract, ClamAV |
| Work model | Everything runs inside the upload. No background work |
| Size | One server. Measured on a PC only: [LOAD-REPORT.md](LOAD-REPORT.md) |
| Tests | 335 passed on SQLite, 339 on MariaDB, 0 failed, on 24 December 2026. Not run again for this plan |

## B. Completed modules

| Module | Status | Note |
|---|---|---|
| PDF, scan, JPG, PNG, Excel (.xlsx), CSV upload | Done | Invented files, and one real Federal Bank layout. Phone photos are mostly refused |
| Bank, account ending, IFSC, period, balances, rows | Done | **The account holder's name is not read** |
| Balance check, monthly figures, salary, EMI, cash, UPI types, NEFT, IMPS, RTGS, cheques, returns | Done | [FINANCIAL-FIGURES.md](FINANCIAL-FIGURES.md) |
| Fraud rules | Done, not measured | [FRAUD-RULES.md](FRAUD-RULES.md) |
| PDF forensics, duplicate file, SHA-256, signature mathematics | Partly | No trusted issuer list. No picture-editing check |
| Income comparison; PAN, GSTIN and IFSC format | Done | Format only, no official source |
| Separate organisations, 4 roles, two-step sign-in, maker-checker | Done | One level only |
| Sealed reports, PDF, JSON, CSV, public check page | Done | |
| Encryption, malware scan, retention, linked audit log | Done | Not proven on a real server |
| API: send and read a statement; keys, repeat protection, 60 calls a minute | Done | 2 addresses |

## C. Missing modules

| Specification | Status | Missing |
|---|---|---|
| 4. Organisations | Partly | YEEDI admin, branches, departments, invitations, limits, usage page. New organisations are added by command line |
| 5A. Statements | Partly | Holder name, several accounts together, old .xls files |
| 5B. Penny drop, bank API, Account Aggregator | Partner | Everything |
| 5C. Forensics | Partly | Picture editing, screenshots, page-by-page comparison |
| 5D. GST | Partner | Registration, returns, e-invoice, e-way bill. Comparing an **uploaded** return with bank credits needs no partner |
| 5E. ITR, AIS, 26AS | None | Reading uploaded files needs no partner; confirming them does |
| 5F. Payslips | None | Reading and comparing with salary credits needs no partner; PF and ESI do |
| 5G. Financial statements | None | Everything. Start with Excel, not scans |
| 5H, 5I. Business and KYC | Partner | Everything except number formats |
| 6. Financial intelligence | Partly | Debt-to-income (EMIs as a share of income exists), business income, a summary of signs |
| 7. DSA platform | None | Everything |
| 8. Lender portal | Partly | Application record, queues for each role, several approval levels, own workflow |
| 9. API | Partly | Webhooks, sandbox, signed requests, usage page. OAuth2 only if a customer asks |
| 10. Billing | None | Everything |
| 11. White label | None | Everything |
| 12. Countries | None | Everything |
| 13. Security | Partly | See J |

## D. Reusable source files

| File | Reuse for |
|---|---|
| `Vault.php`, `Money.php`, `Db.php`, `helpers.php` | Everything, unchanged |
| `Auth.php`, `Totp.php` | Everything. Needs more roles and branch limits |
| `Verification.php` | Bank statements. Its review and report parts should be shared by other document types when the second type is built, not before |
| `ReportPdf.php` | All reports |
| `Statement.php`, `Xlsx.php`, `Scan.php` | Reading payslips, ITR and GST files |
| `Forensics.php`, `Malware.php` | Every uploaded document |
| `Analyzer.php`, `Figures.php`, `Rules.php`, `Income.php` | Income, GST and payslip comparison |
| `NumberCheck.php` | Format check before any paid lookup |
| `bin/migrate.php`, `bin/check-data.php`, `bin/purge.php`, `deploy/` | Every new table must join the data check, the retention job and the backup |
| `tests/` | Existing tests are the safety net: none may be weakened |

## E. Existing tables

13 tables, plus `schema_migrations`.

| Group | Tables |
|---|---|
| Organisations and people | `tenants`, `users`, `recovery_codes`, `login_attempts` |
| API | `api_keys`, `api_requests` |
| Cases | `verifications`, `statement_transactions`, `findings`, `reviews`, `reports` |
| Records | `audit_events`, `demo_requests` |

## F. Required new tables

A table is added only with the feature that uses it. Each one that holds customer data gets `tenant_id` in its foreign key, as today, and a numbered up and down script.

| Phase | Table | Holds |
|---|---|---|
| Base | `platform_users` | YEEDI staff, with a separate sign-in |
| Base | `units` | Region, branch or department: `tenant_id`, `parent_id`, `kind`, `name` |
| Base | `invitations` | Hashed one-time code, role, unit, end date |
| Base | `tenant_modules` | Module on or off, monthly limit, contract reference, who approved it |
| Base | `usage_events` | One row for each billable check. Never changed, only added |
| Base | `jobs` | Background work, with attempts and next time |
| Applications | `applications` | Loan application: customer reference, unit, owner, status, amount |
| Applications | `application_checks` | Links an application to its cases |
| Applications | `consents` | Purpose, text version, time, end date, withdrawal |
| Accounts | `account_checks` | Method, provider reference, status, name returned, match. The account number is encrypted |
| Accounts | `provider_calls` | Provider, time, result, cost. Never the content |
| DSA | `partner_links` | Which DSA works for which lender, from when, with what rights |
| DSA | `leads`, `commission_rules`, `commission_entries` | Leads; rules with dates; a list that is only added to |
| Documents | `documents`, `document_fields` | Payslip, ITR, GST or financial statement, and the fields read from it |
| Billing | `price_rules`, `invoices`, `invoice_lines`, `payments` | Prices with start and end dates; numbered invoices |
| API | `webhook_endpoints`, `webhook_deliveries` | Address, signing secret, each attempt |
| White label | `brands` | Logo, colours, domain |

**Changes to existing tables**

| Table | Change |
|---|---|
| `tenants` | `kind` (bank, NBFC, DSA and so on), `country` |
| `users` | `unit_id`; more roles in the check rule |
| `verifications` | `unit_id`, `application_id`, both may be empty so old cases stay valid |

## G. Multi-tenant architecture

```mermaid
flowchart TD
  Y[YEEDI admin: organisations, modules, prices, usage. No customer data] --> L[Lender: one tenant]
  Y --> M[DSA: one tenant]
  L --> B1[Region] --> B2[Branch] --> P1[Officer: own branch only]
  M --> N1[Sub-DSA or branch] --> N2[Agent: own leads only]
  N2 -- partner_links: uploads for the lender --> L
  L -- status only --> N2
```

1. **One organisation, one tenant.** One database, as now. The foreign keys already stop a row from pointing at another organisation's case.
2. **Branches are inside a tenant.** An officer sees their own branch and those below it. This goes into the one function that opens a case (`owned()`) and into every list.
3. **A separate company is a separate tenant**, also a sub-DSA with its own business. Its link to a lender is one row that the lender approves and can end at any time.
4. **No other path between tenants.** A DSA's upload is saved in the lender's tenant.
5. **YEEDI staff cannot open cases.** They see organisations, usage and invoices. Help with a case needs the lender's permission, a time limit and an audit entry.
6. **Tests for every new page:** another tenant, another branch and an ended partner link must all be refused.

**Later, not now:** a database for each country, or for a large bank that asks for its own.

One limit of this design: the same statement used at two lenders is **not** found, because lenders' data is not compared. Doing that needs their agreement and legal advice.

## H. Roadmap

Your ten phases stay. I moved two things: the server comes before the large portals, and Phase 3 starts with contracts, because other people set that pace.

| Step | Your phase | Content | Needs from you | Done when |
|---|---|---|---|---|
| 0 | 1 | Audit: this file, [AUDIT.md](AUDIT.md), [PILOT-AUDIT.md](PILOT-AUDIT.md) | Your decisions below | You approve a block |
| 1 | 4, part 1 | **Organisation base:** YEEDI admin, branches, invitations, module switches, usage count | Approval; an email service for invitations | Tests prove separation by tenant and branch |
| 2 | 2 | Holder name; layouts for HDFC, SBI, ICICI; measured accuracy | **Consented real statements** | Targets met on files I have not seen |
| 3 | 9, part 1 | Real server, backup restored, alerts, outside security test | Server and domain in India, a test company | [CHECKLIST.md](CHECKLIST.md) part 4 and 5 |
| 4 | 9, part 2 | **Pilot with one lender: statements only** | One lender, one agreement | Pilot report, including misses |
| 5 | 3 | Penny drop, then bank API, then Account Aggregator | Provider contract and test access | One real check with each method, reconciled |
| 6 | 4, part 2 | Applications, queues, several approval levels | What the pilot lender asks for | The lender uses it for real files |
| 7 | 5 | DSA portal | A lender that works with a DSA; lawyer's answer on point 1 | A DSA sees only its own leads |
| 8 | 6, 7 | Payslip, ITR and GST files compared with bank credits; financial statements | Consented samples of each | Accuracy measured for each type |
| 9 | 8 | Webhooks, sandbox, billing, white label | Prices, GST details, an accountant | First correct invoice |
| 10 | 10 | First country outside India | A customer there, local law | Own database in that country |

## I. Effort

This is **my own working time**, with tests, estimated from similar tasks in this project. It leaves out your approvals, contracts, real files and outside tests, which will take most of the calendar time. Later steps are less certain.

| Module | Effort | Waits for |
|---|---|---|
| YEEDI admin, organisation page, module switches, limits | 1–1.5 hours | Nothing |
| Branches, more roles, own-branch limits on every page | 1–1.5 hours | Nothing |
| Invitations by email | 30–45 minutes | Email service |
| Usage count and page | 30 minutes | Nothing |
| Background jobs | 45–60 minutes | Nothing. Needed for webhooks and providers |
| Holder name and name comparison | 30–45 minutes | Real files to prove it |
| Real bank layouts | Unknown | Real files |
| Bank account checks: common part, with a clearly marked test provider | 1–1.5 hours | Nothing |
| Each real provider | 30–60 minutes | Contract, documents and test access |
| Account Aggregator | 1–2 hours | Lender's registration, partner |
| Applications, queues, several approval levels | 2–3 hours | Better after a lender's comments |
| DSA portal with leads and commission | 3–4 hours | A lender, and your lawyer's answer on point 1 at the top |
| Payslip, ITR and GST files | 1–2 hours each | Samples |
| Financial statements from Excel | 1.5–2 hours | Samples |
| Several accounts together, summary of signs | 1 hour | Nothing |
| Webhooks | 30–40 minutes | Background jobs |
| Sandbox and API guide | 45–60 minutes | Nothing |
| Prices, invoices, credit notes | 2–3 hours | Prices, accountant |
| White label: logo, colours, reports | 1 hour | Nothing. Own domains need server work |
| First country pack | 2 hours for identifiers and formats | Local law and samples |

Together this is **about 24 to 35 hours of my work**, without the unknown lines. The provider, payslip, ITR and GST lines count once for each item.

## J. Security and compliance gaps

| # | Gap | Before |
|---|---|---|
| 1 | No outside security test | Any customer data |
| 2 | Never run on a real server; backup and malware scan not proven there | Any customer data |
| 3 | On this PC, MySQL `root` has no password and listens on all addresses | Now, if others use the network |
| 4 | An administrator of the database could delete the newest audit entry unseen (defect 14) | Pilot |
| 5 | PDF programs run under the website's account (defect 16) | Pilot |
| 6 | One encryption key for everything, with no way to change it | Second customer |
| 7 | Cases and amounts stay in the database forever. Only files and descriptions are removed | Pilot; you and a lawyer decide |
| 8 | Consent is a text note: no purpose, end date or withdrawal | Provider connections |
| 9 | No incident plan, no alerts | Pilot |
| 10 | API keys have no end date and no address limit | API customers |
| 11 | Account checks need full account numbers. Today only a masked one is saved | Step 5; needs your approval |
| 12 | Backups on this PC still hold readable descriptions | When you confirm deletion |

**For your lawyer.** This is a question list, not legal advice:

- Most duties of the DPDP Act and Rules are reported to start in **mid-May 2027** ([one summary](https://www.legal500.com/firms/237811-saga-legal/c-india/news-and-developments/the-privacy-timer-starts-now-analysing-the-dpdp-rules-and-its-18-month-countdown)). I did not read the official notice for the date.
- Is YEEDI a processor for the lender, a lending service provider, or both?
- Do the digital lending rules cover DSAs who meet customers in person?
- May a DSA receive commission data that shows a loan amount?
- How long may cases be kept?

## K. Integration dependencies

**No provider is connected, and no provider has been asked.** Until a contract exists, every one of these checks says "not checked".

| Integration | Needed first | Who can hold it |
|---|---|---|
| Penny drop | Provider contract, prices, test access, a funded account | YEEDI or the lender. The provider moves the money, never YEEDI |
| Bank API | Agreement with each bank or one provider. Features differ by bank | YEEDI or the lender |
| Account Aggregator | A regulated receiver, plus a technical partner | The lender |
| GST returns | A GST Suvidha Provider, and the taxpayer's own permission with a one-time code ([explained here](https://tallysolutions.com/gst/gst-asp-consent-what-is-it-and-how-will-it-work-for-taxpayers/)) | Provider |
| PAN, company, Udyam, licence, voter ID | Contract with an authorised provider for each | To be confirmed for each |
| ITR, AIS, 26AS | The customer uploads the file. No official automatic route was checked | Customer |
| PF and ESI | Not researched | Unknown |
| Credit bureau | Membership or an authorised route. Not researched | Normally the lender |
| Email | Any service with data in India | YEEDI |
| Payments and GST invoices | Payment provider, YEEDI's GSTIN, accountant | YEEDI |

## L. Pilot readiness

**Not ready for customer data. Ready for a demonstration with invented data.**

| Requirement | State |
|---|---|
| Main flow, roles, reports, audit log | Ready |
| Tests | Ready, on invented data |
| Accuracy on real statements | **Not measured. This is the largest risk** |
| Real server, restored backup, malware scan there | Files written, not run |
| Outside security test, legal review | Not started |
| Consent form, retention period | Not decided |
| One lender with an agreement | None |
| Speed | Enough. On the planned server the disk is the limit: about 150 uploads a day |

**Smaller option:** steps 2, 3 and 4 only. The pilot needs none of the new portals, because one lender with its staff already fits today's program.

## Decisions still needed

1. The two open decisions in [VALIDATION-PLAN.md](VALIDATION-PLAN.md).
2. Who will find the first lender?
3. Who will ask penny drop providers for prices and test access?

## Not checked

The site's look on all pages, real files, prices or features of any provider, current law beyond the pages linked here, and the tests, which were last run on 24 December. I also wrote most of this code, so this is **not an independent audit**.
