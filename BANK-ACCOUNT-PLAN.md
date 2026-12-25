# Plan: bank account verification, India and international

Written on 25 December 2026, after inspecting the code. **Status: "India first" approved on 25 December 2026. Blocks 1 to 4 are built; see [Status](#status).** No provider is connected, and none has been asked.

## Short answer

- It fits the existing program. No new technology, and no change to how statements are read or checked.
- **Without any provider it can reach level 1, and level 2 where a bank list is available.** Levels 3 to 5 need a provider contract.
- Your 19 tables become **12 new ones**. One you listed already exists, and the others can be combined.
- The first release would be `v0.10.0`. `v0.9.0` stays unchanged.

## Findings that change the design

| # | Finding | What I propose |
|---|---|---|
| 1 | **The website's PHP has no network on the server, on purpose** (`deploy/php-service.conf`), so that a harmful PDF cannot call out | Keep it. The website saves a request. A separate program, `bin/account-worker.php`, runs under its own account and calls the provider |
| 2 | **There is no YEEDI administrator.** `admin` means the administrator of one customer | A flag on YEEDI's own organisation. Its admins manage countries, providers, keys and prices, and see counts, never a customer's records |
| 3 | **Levels 4 and 5 can mislead.** A provider may return a holder's name that belongs to someone else | See the rules below. A mismatch never gets above level 3 |
| 4 | **There are no branches or DSA links** in the program | Not in this module. They belong to the organisation base in [PLATFORM-PLAN.md](PLATFORM-PLAN.md). Until then every limit is by organisation and role |
| 5 | The statement reader keeps **only the last 4 digits** of the account number and does not read the holder's name | Compare last 4 digits, bank, and IFSC where the statement shows it. A person types the full number and name. Reading the name waits for real statements |
| 6 | The IFSC check of one provider covers **only the bank, not the branch**: "IMPS verifies only the first five characters" ([Cashfree](https://www.cashfree.com/docs/api-reference/vrs/v2/bav-v2/bank-account-verification-sync-v2.md)) | The report never says that the branch was confirmed by such a check |
| 7 | PHP's `intl` extension, needed for transliteration, is not switched on here and not in `setup.sh` | Names in different scripts go to manual review. Transliteration later, if you approve the extension |
| 8 | Name services such as UK Confirmation of Payee and EU Verification of Payee are built for **payment service providers** ([Pay.UK](https://www.wearepay.uk/what-we-do/overlay-services/confirmation-of-payee/), [EPC guide](https://www.europeanpaymentscouncil.eu/sites/default/files/kb/file/2025-11/EPC071-25%20Guide%20to%20the%20VOP%20Scheme%20Adherence%20Process%20v2.0.pdf)). YEEDI probably cannot join directly | Reach them only through an authorised provider. I did not read the exact joining rules |

## Verification levels

A level is reached only when all levels below it are reached.

| Level | Reached when | Never means |
|---|---|---|
| 1 `FORMAT_VALIDATED` | The identifiers have the right form, and the checksum where one exists | That the account exists |
| 2 `BANK_IDENTIFIED` | The code is in a dated bank list | That the branch or account is open |
| 3 `ACCOUNT_VERIFIED` | The provider answered that the account exists | Who owns it |
| 4 `OWNERSHIP_VERIFIED` | The provider itself confirms the person given as holder, or returns a holder's name that is an exact or normalised match | That the person is honest |
| 5 `NAME_MATCHED` | The provider returned the name **and** our own comparison is exact or normalised | That a statement is genuine |

- No answer, an error or a timeout: the level stays where it was, and the check says `not_checked`.
- Partial match: level 3 and manual review. The reviewer's decision is shown apart and **does not raise the level**.
- Mismatch: level 3, status `MISMATCH`.
- When a provider confirms the person without returning the name, level 4 is the highest possible.

## What each country can do without a provider

| Country | Identifiers | Level 1 | Level 2 needs |
|---|---|---|---|
| India | IFSC, account number | Form only. No checksum exists for all banks | RBI's list of branches, [dated 15 December 2026](https://rbi.org.in/Scripts/neft.aspx) |
| United States | Routing number, account number | 9 digits with checksum | A licensed or permitted list |
| United Kingdom | Sort code, account number, IBAN | 6 and 8 digits; IBAN checksum | A permitted list |
| European Union, 27 countries | IBAN, BIC | IBAN length for each country, and checksum | A list for each country |
| Canada | Institution, transit, account number | 3 and 5 digits | A permitted list |
| Australia | BSB, account number | 6 digits | [AusPayNet's BSB file](https://bsb.auspaynet.com.au/), updated monthly |
| UAE, Saudi Arabia | IBAN, BIC | 23 and 24 characters, and checksum | Central bank codes |
| Singapore | Bank code, branch code, account number, BIC | Form only | A permitted list |
| Others | IBAN, BIC, or own rules | From the country's settings | A list you load |

I have not checked the terms of use of any list. Each country's rule will be read from an official source while building, with source and date saved beside it. Where I find no official source, the check says `not_checked`.

### India: what the rules rest on

| Rule | Source |
|---|---|
| IFSC: 4 letters, a zero, 6 letters or digits | RBI, questions and answers on NEFT, updated 20 November 2026 |
| Account number: 6 to 34 letters or digits | **No official rule was found.** The often quoted 9 to 18 digits come from consumer websites. So level 1 says little about an Indian account number |
| Bank and branch | RBI's list as on 15 December 2026. RBI allows its material to be reproduced unchanged when RBI is named; every report names the list and its date. Have a lawyer confirm this for commercial use |

### How names are compared

| Result | When | Level |
|---|---|---|
| Exact | Same text | 5 |
| Normalised | Same words after removing capitals, marks and titles and writing out Pvt, Ltd, Co; also other spacing, or another word order for a person | 5 |
| Partial | Initials, a missing middle or other name, a cut-off name, another legal form, or similar spelling (80 percent for India, **a first choice, not measured**) | 3, manual review |
| Review | Letters other than Latin that are not identical | 3, manual review |
| Mismatch | Everything else | 3 |

## Tables

### Reused

| Table | Use |
|---|---|
| `tenants`, `users` | Organisation, roles. `tenants` gets one new column, `is_operator` |
| `api_keys`, `api_requests` | API access and the limit of 60 requests a minute |
| `audit_events` | Your `verification_audit_events`. Already chained, so changes are noticed |
| `verifications` | Optional link from an account check to a statement. Not changed |

### New

| Table | Covers from your list | Limited by `tenant_id` |
|---|---|---|
| `countries` | `countries`, `country_currency_settings`, name-matching limits | No, no customer data |
| `country_rules` | `country_bank_identifier_rules` | No |
| `bank_directory` | `bank_directory`, with source and date | No |
| `providers` | `bank_verification_providers`: addresses, time limit, retries, rate limit, status, contract record | No |
| `provider_methods` | `provider_country_coverage`, `provider_method_capabilities`, `verification_pricing` | No |
| `provider_credentials` | `provider_credentials`: encrypted, sandbox and production apart, with versions | No |
| `account_checks` | `bank_account_verifications`: number encrypted, only the last 4 digits readable | Yes |
| `account_consents` | `verification_consents`: purpose, wording, given, expires, withdrawn | Yes |
| `provider_calls` | `verification_provider_requests`, `verification_provider_responses`, `verification_transactions`: result, time, cost; content encrypted | Yes |
| `provider_webhooks` | `verification_webhooks`: signature result, content encrypted, each event once | After it is matched to a check |
| `account_names` | `verification_name_matches`: names encrypted, method and result | Yes |
| `account_reports` | `verification_reports`: sealed, never changed | Yes |

`verification_methods` stays a fixed list in the code, because each method needs code. Amounts are `DECIMAL` with a currency, and whole minor units in PHP.

**Smaller option:** keep country rules in a PHP file instead of `countries` and `country_rules`. That is less to build and test, but YEEDI's admin could not change them on a page, which you asked for.

### Migrations

Each has an up and a down script, and is added to `database/schema.sql`.

| File | Content |
|---|---|
| `002_operator` | Column `tenants.is_operator` |
| `003_countries` | `countries`, `country_rules`, `bank_directory` |
| `004_providers` | `providers`, `provider_methods`, `provider_credentials` |
| `005_account_checks` | `account_checks`, `account_consents`, `account_names`, `account_reports` |
| `006_provider_calls` | `provider_calls`, `provider_webhooks` |

## Files

### New

| File | Purpose |
|---|---|
| `src/BankId.php` | Format and checksum: IFSC, IBAN, BIC, routing number, sort code, transit, BSB |
| `src/NameMatch.php` | Name comparison, with the rules of each country |
| `src/AccountCheck.php` | The check itself: create, consent, levels, status, review, report, seal |
| `src/Provider.php` | What every adapter must offer, the call with time limit, signature check |
| `src/providers/Cashfree.php`, later `Setu.php`, `Decentro.php`, `Digio.php` | One adapter each |
| `src/account_routes.php` | Website and API addresses, so that `routes.php` stays readable |
| `bin/account-worker.php` | Sends requests, asks for late answers, reads webhooks, works through bulk files |
| `bin/import-banks.php` | Loads a bank list from a file |
| `views/account_*.php` | About 5 customer pages: new, list, one check, bulk, report |
| `views/operator_*.php` | About 5 YEEDI pages: countries, banks, providers and keys, prices and usage, failures |
| `deploy/account-worker.service` | The worker, under its own account, with network but without access to stored documents |
| `tests/accounts.php`, `tests/fake-provider.php` | Tests and a test provider that refuses to run in production |
| `API.md` | API guide |

### Changed, with small additions

| File | Change |
|---|---|
| `src/bootstrap.php`, `src/routes.php` | Load the new files and addresses |
| `src/Auth.php` | Permission `operate`, only for YEEDI's organisation |
| `src/ReportPdf.php` | A second report type. The statement report stays the same, proven by comparing its PDF before and after |
| `views/layout_app.php`, `views/show.php` | Menu items; button "Check this account" |
| `views/check_report.php`, its route | Also finds account reports |
| `views/developers.php` | Link to the new addresses |
| `bin/check-data.php`, `bin/purge.php`, `bin/erase-case.php` | Include the new tables |
| `deploy/grants.sh`, `deploy/setup.sh`, `deploy/check.sh` | Rights, worker, alarm when it stops |
| `database/schema.sql`, `tests/run.php`, `.github/workflows/tests.yml` | Tables and tests |
| `config.sample.php` | `provider_mode`, empty by default: no calls |

**Not touched:** `Statement`, `Analyzer`, `Figures`, `Rules`, `Forensics`, `Scan`, `Malware`, `Money`, `Totp`, `Vault`, `Income`, `NumberCheck`, `Verification`. The IFSC rule in `NumberCheck` is used, not copied.

## How a check runs

1. A person or the API gives country, identifiers, holder's name and consent.
2. The website checks the form and the bank list. That gives level 1 or 2 at once.
3. When a method is chosen, consent is recorded and the request waits as `PENDING`.
4. The worker calls the provider and saves the answer, encrypted.
5. A late answer comes by webhook. The website checks the signature and saves it; the worker reads it. A wrong signature is refused and counted.
6. Names are compared, the level is set, and the report is sealed. Every step is in the audit log.

**Money is protected like this:** one request number for each check, sent to the provider when it supports that. After a timeout the worker first **asks for the result** and never pays twice by itself. Another provider is used only when you switched that on for that method, with a limit on cost.

### As built in block 3

- **Cashfree's delayed call, not the instant one.** Only the delayed call takes a request number of ours. With it a repeat is refused, and after a timeout the worker can ask for the result. The instant call offers neither.
- **A webhook only means "ask now".** Its contents are never used as a result. Cashfree's pages describe two different signatures; the one with the time stamp in the header is built. If Cashfree uses the other, its webhooks are refused and results still come, because the worker asks by itself.
- **The worker checks the signature, not the website,** so that the website never holds provider keys. The website stores at most 500 unchecked messages for each provider.
- **The holder's name is not sent to Cashfree.** We compare it ourselves.
- `ACCOUNT_IS_VALID` counts as "exists" and `INVALID_ACCOUNT_FAIL` as "does not exist". Every other code, such as a blocked or NRE account, stays `not_checked`, with the code in the report. This grouping is ours; have Cashfree confirm it.
- A result from a test system says "TEST ONLY" in its report.
- There is **no automatic second provider**.

### As built in block 4

- **A method is offered only when a provider is connected for it,** with its price. Otherwise only the format and bank check is offered.
- **Bulk upload takes CSV, not Excel.** The whole file is checked first, and one wrong line saves nothing. The same file again never makes a check twice. A file of 500 lines took 11 seconds on this PC.
- **Statement comparison** covers the last 4 digits, bank and IFSC. The name is always `not_checked`, because the statement reader does not read it.
- **Production needs two administrators of YEEDI.** Another production address or contract record ends the approval.
- The address of a provider must belong to its own domain, so that nobody can redirect keys. The list of domains is in the adapter.
- YEEDI's pages show counts, never a customer's record. Country rules and bank lists cannot be edited there: rules need a source and a test, and lists are loaded on the server.
- **The website's database login can now change** `countries`, `providers` and `provider_methods`, and save keys. It still cannot read keys. Two-person approval is enforced by the program, not by the database.

### As built for international countries

- YEEDI's menu has **Domestic** (India) and **International**. An administrator switches each country on or off. Customers get an International tab only when at least one is on.
- 34 countries are included, all switched off: 27 of the EU, UK, UAE, Saudi Arabia, US, Canada, Australia, Singapore. **They reach level 1 only,** because there is no permitted bank list and no provider.
- **IBAN:** length and check digits. The layout inside is not tested, because SWIFT's registry could not be read. The lengths are from iban.com, data of 8 May 2026.
- **United States:** 9 digits with check digit. **Canada:** `0`, institution, transit. **Australia:** BSB. **Singapore:** BIC. **United Kingdom:** sort code and 8 digits; the checksum of each bank (Vocalink) is not built.
- **Not all sources are official.** BIC, US and BSB rules rest on Wikipedia, and the US account length on software guides. Each source is shown on the country's page. Replace these before a customer relies on them.
- A new country, or another rule, needs a numbered database change, because a wrong rule would refuse right accounts.
- Each provider's adapter names the countries it covers. Cashfree covers India.

## Security

| Subject | Rule |
|---|---|
| Provider keys | Encrypted with a key derived from `app_key`. Entered once, never shown again, only the last 4 characters. A new version replaces the old |
| Sandbox and production | Separate keys and addresses. Production needs `provider_mode` on the server, a recorded contract, and approval by a second YEEDI admin |
| Account numbers and names | Encrypted; masked on pages, in the API and in reports. The holder's name is shown in full only to users of that organisation |
| Deletion | After `retention_days` the number, names and answers are removed. The sealed report keeps the masked number, but **also the holder's name**; tell your lawyer |
| Provider addresses | Only `https`, only from the list a YEEDI admin approved, no forwarding |
| API | Existing keys and limits, `Idempotency-Key` required |
| Maker and checker | The person who created a check never decides it |

## API

Same style as today: form fields in, JSON out, `Authorization: Bearer`.

| Address | Purpose |
|---|---|
| `POST /api/v1/bank-verification/domestic` and `/international` | New check |
| `POST /api/v1/bank-verification/bulk` | CSV or Excel file. At most 500 lines at first |
| `GET /api/v1/bank-verification/{id}` and `/{id}/report` | Result, PDF |
| `GET /api/v1/countries`, `/countries/{code}/banks`, `/bank-verification/providers` | Lists. Providers without keys, addresses or cost |
| `POST /api/v1/bank-verification/webhooks/{provider}` | For the provider only. Checked by signature, not by API key |

All 16 of your statuses are used. Failed or unavailable never becomes a success.

## Providers

| Provider | Public documents | Can be built before a contract |
|---|---|---|
| Cashfree | [Account check](https://www.cashfree.com/docs/api-reference/vrs/v2/bav-v2/bank-account-verification-sync-v2.md) and [webhook signature](https://www.cashfree.com/docs/api-reference/webhooks/payloads-and-signatures.md) are public | Yes, tested with the examples they publish. **Not a live test** |
| Setu | [Penny drop and reverse penny drop](https://docs.setu.co/data/bav/reverse-penny-drop/api-integration) are public. Test keys only after sign-up | Probably |
| Decentro | [Account check v3](https://docs.decentro.tech/reference/validate-bank-account-v3.md) has a public page. Not read in full | Probably |
| Digio | A page exists; not read | Unknown |
| Outside India | None chosen | No |

**I recommend Cashfree first and the others when you choose them.** An adapter without test access is code nobody can prove. Until then a provider shows "Not connected".

The provider's address, keys, prices and methods are settings. How to read its answer must be code in its adapter, because each answers differently.

## Order of work

Times are my own working time, a rough estimate. Waiting for you or a provider is not included.

| Block | Your phase | Content | My time | Needs |
|---|---|---|---|---|
| 0 | 18 | New backup, tested on a copy | 5 min | Approval |
| 1 | B | Tables, YEEDI admin, levels, consent, report seal | 25 min | Approval |
| 2 | C, D | India and the country packs, bank list import, name matching | 30 min | Bank lists you may use |
| 3 | E | Worker, test provider, Cashfree adapter, webhooks | 30 min | Nothing |
| 4 | F | Customer pages, bulk file, statement comparison, YEEDI pages | 35 min | Nothing |
| 5 | G, H | API, PDF report, API guide, all tests, server files | 30 min | Nothing |
| 6 | I | Sandbox | 20 min for each provider | Your test account and keys |
| 7 | J | Production | 20 min for each provider | Contract, legal check, funded account, real server |

Blocks 1 to 5 are **about 2.5 hours**. I would stop after each block with test results. The real database is changed only after you say so.

**A smaller first step:** blocks 1 and 2 for India only, then a real provider. It gives your first lender something useful sooner; the other countries have no provider or customer yet.

## Tests

All 22 cases on your list, plus: no level is ever skipped, a timeout never pays twice, a webhook sent twice counts once, a customer admin cannot open YEEDI pages, YEEDI cannot open customer records, no key or full number appears in logs, pages, API or reports, and every migration goes up and down. All existing tests must stay green.

## Status

| State | What |
|---|---|
| Completed | Inspection, this plan, blocks 0 to 4, on invented data |
| Completed | Migrations 002 to 008 on `fintrust_india` |
| Completed | Domestic and International pages, and format rules for 34 countries, on invented data |
| Pending | Migration 009 on `fintrust_india`: your approval. RBI's bank list. Block 5 for India |
| Blocked | Levels 3 to 5 with real data, sandbox, production: no contract or keys. Level 2 outside India: no permitted bank lists |
| Untested | Blocks 5 to 7. Cashfree itself, also its sandbox. RBI's real list. Name matching on real names. Blocks 1 to 4 on MySQL 8 and on a real server |

## Decisions needed

Owner's answer to 1: **India first.** For 2 to 5 my recommendations are used until you say otherwise.

1. **All countries at once, or India first?** I recommend India first, with the country framework built so that others are added as settings.
2. **Whose provider contract?** YEEDI's for all customers, or each lender's own? This decides whose keys are stored. I recommend YEEDI's for the pilot, if the provider and your lawyer allow resale.
3. **Are the level rules accepted,** above all that a mismatch or partial match stays at level 3?
4. **Only Cashfree first?**
5. **Branches and DSA stay in the organisation base?**

A lawyer must confirm: consent wording, whether YEEDI may resell these checks, sending personal data to providers, and the law of each other country. In India the main duties of the data protection rules are [reported to start in May 2027](https://www.scconline.com/blog/post/2025/12/26/digital-personal-data-protection-rules-2025-key-highlights/).

## Not checked

Provider prices and sandbox access; the full documents of Setu, Decentro and Digio; terms of use of bank lists; the law outside India; how the worker behaves on a real server.
