# Payment pattern rules

These rules point a reviewer to payments worth a question. They never say that a customer committed fraud, and they do not decide a case. The code is [src/Rules.php](src/Rules.php).

**Status:** built and tested on invented statements. The limits were chosen by judgement. Nobody has measured how often they are wrong on real statements, so agree them with the lender and measure them before relying on them.

| Rule code | Raised when | Severity | Confidence | Ordinary reasons | Recommended review |
|---|---|---|---|---|---|
| `NEGATIVE_BALANCE` | Any balance is below zero | Medium | High | Overdraft or cash credit account | Check the account type and limit |
| `CASH_DEPOSITS` | Cash is ₹50,000 or more and at least 30% of all credits; or 3 or more deposits from ₹45,000 up to just under ₹50,000 | Medium | Medium | Shops and cash businesses | Ask for the source and sales records |
| `ROUND_TRIP` | ₹50,000 or more leaves, and the same amount (within 1%) comes back within 3 days. Money that comes in and then leaves counts only when a name matches | Medium | Medium with a matching name, otherwise low | Cancelled deal, own accounts | Ask who the other party is |
| `SUDDEN_CREDIT` | A credit of ₹50,000 or more is at least 3 times the average daily balance before it, after the first 30 days | Medium if it comes in the last 10 days or 80% is paid out within 7 days, otherwise low | Low | Sale, gift, matured deposit | Ask for the source; judge the average balance without it |
| `PAY_CHANGED` | A salary is at least 1.5 times the usual one; the sender's name changes; or the first salary comes 60 days or more after the statement starts | Medium | Low | Bonus, arrears, new job | Compare with salary slips; confirm employment |
| `RETURNED_PAYMENT` | A description mentions a returned cheque or mandate. The fee for it is not counted | Medium; high from 3 | Medium | Short of money for a day | Ask why, and whether it was paid later |
| `UNUSUAL_NARRATION` | A description has no words, or misspells salary, interest, transfer or payment. UPI notes are skipped, because customers type them | Low | Low | Misread scan, customer's own note | Compare with the page |

Other rules in `src/Verification.php`:

| Rule code | Raised when | Severity | Ordinary reasons |
|---|---|---|---|
| `SAME_ROWS_OTHER_CUSTOMER` | At least 3 transactions have the same date, amount and balance as another customer's case in the same organisation | Medium; high if the account numbers differ | Joint account, second application |
| `OUTSIDE_PERIOD` | Transactions lie outside the printed period | Medium | Misread date |
| `PERIOD_GAP` | More than 31 days at one end of the printed period hold no transactions | Medium | Little-used account |

Older rules there still apply: repeat file, difference from an earlier file, future dates, duplicate rows, and balances or totals that do not add up.

## What each finding holds

Finding ID, title, rule code, severity, confidence, evidence (transaction numbers and amounts), the first page, ordinary reasons, and the recommended review. Confidence is low, medium or high. A percentage would look measured, and it is not.

## Good to know

- Names and descriptions are compared inside the program but never written into these findings.
- The rules read the bank's wording. A salary without the word "salary", "sal", "payroll" or "wages" can be marked as likely salary, but `PAY_CHANGED` does not use it.
- Two rules need enough data: 30 days for sudden credits, and 3 salaries for a jump or a new sender. If a statement holds less, the result says `PATTERNS_NOT_CHECKED`.
- A pattern is not a sign of editing. The accuracy tool does not count it as catching an altered file, or as a false alarm.
- Cases saved before these rules keep their old findings.

## Not built

Unusual outgoing transfers, round amounts, gambling payments, and comparing several accounts. EMI patterns belong with the financial figures.
