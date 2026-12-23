# How each financial figure is worked out

The code is [src/Figures.php](src/Figures.php). The case page and the report show the same method beside every figure. The report seals the results together with the method text, so a later program change cannot alter them.

**Status:** built, and tested against answers worked out by hand on invented statements. Not measured on real statements. These figures describe one account. They are not a credit decision.

## Common rules

- Money is added in whole paise, never with decimals. A division is cut to a whole paisa, and a percentage to a whole percent.
- **Full months:** averages use full calendar months only. The first month counts if its first transaction is on day 1, 2 or 3. The last month counts if its last transaction is within the last 3 days. Months between them always count, also without transactions. A quiet account can lose a month this way.
- **Income seen:** all credits except those described as a loan, refund, own transfer or returned payment. It can still hold gifts, money from friends and cash. It is not proof of income.
- Types such as salary, EMI and cash come from the description text. If no description says "salary", "sal", "payroll" or "wages", the largest regular transfer from one payer is used and marked **likely**: 3 or more payments, 24 to 37 days apart, amounts within 25% of the middle one, not UPI, cash or cheque. It can also be rent or a client.
- If there are signs of editing, balances do not follow, or lines could not be read, the page says not to rely on these figures.

## The figures

| Figure | Method |
|---|---|
| Average monthly balance | For each full month, add the end-of-day balance of every day and divide by the days. A day without transactions keeps the balance of the day before. Then average the months |
| Average monthly credits, debits | All credits, or debits, in full months ÷ number of full months |
| Average left over each month | Average credits − average debits. Also counts the months in which more was paid out than came in |
| Average monthly income seen | Income seen in full months ÷ number of full months |
| Lowest month, as a share of that income | Lowest month's income seen ÷ average × 100. Needs 3 full months. This is the income stability figure |
| Usual monthly salary | Add the salary credits in each full month, then take the middle value. Also shows how many months had one, and the pay days |
| Cash in the income seen | Cash deposits ÷ income seen, over the whole statement |
| Largest single credit | Largest credit ÷ income seen, over the whole statement. A high share means the income depends on one payment |
| EMIs each month | Latest amount of each EMI, added up. An EMI counts if it says EMI or loan, or is a mandate to a finance company (**likely** EMI, shown apart), was paid in 2 or more months, and was paid in the last 35 days |
| EMIs, as a share of income seen | EMIs each month ÷ average monthly income seen × 100 |
| Loans received | Number and sum of credits that say loan or disbursed |

## Repeated payments

Payments are one group when the payee's words are the same and the amount is within 5% of the one before, because a changing interest rate moves an EMI. A NACH, ACH or ECS payment to a finance company in 2 or more months is a likely EMI and is added. Any other such payment is listed and counted in the text, but **not** added: it may be a loan, an investment or insurance.

An EMI seen in one month only is not added either. If an EMI was seen once, or a regular mandate may be a loan, and no other EMI was found, the result is "Not enough data". If there is no sign of a loan it is "None found". It is never shown as zero.

## Known limits

- Loans paid from another account, in cash or by card are not visible. A credit report is needed for all debts.
- Two loans with the same payee and nearly the same amount are counted as one.
- An EMI that was returned and paid again still counts once a month.
- The four older figures at the top of the money summary use the whole statement, not full months.
- Cases saved before these figures existed do not have them. Their sealed reports were not changed. If such a case gets a new report version, it says "Not worked out".

## Not built

Several accounts together, income by customer or supplier, and seasonal patterns.
