# Rules for work on YEEDI FINTRUST India

- Stack is fixed: plain PHP 8.1+, MySQL or MariaDB, no framework, no Composer packages.
- Money is integer paise in PHP and DECIMAL in the database. Never floats for sums.
- Every query on customer data is limited by `tenant_id`.
- A check that did not run says `not_checked`. Never invent a result, partner or approval.
- Never open, copy or print files in `storage/`, `backups/` or `validation/files/`, or any real statement. Tests use invented data only.
- Never put passwords, keys or statement contents in logs, commits or chat.
- Outside programs run through `Statement::run()` with its time limit.
- Table changes are numbered up and down scripts, run through `bin/migrate.php`.
- Never weaken or delete a test to make it pass.
- Ask before: deleting files, installing software, adding a dependency, editing `config.php`, pushing to GitHub, or touching any database except an empty test one.
- If one problem fails 3 fixes in a row, stop and report.
- One commit per task. Finish with files changed, exact test output, and what was not tested.
