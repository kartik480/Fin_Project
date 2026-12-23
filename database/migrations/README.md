# Database changes

One change is two files: `001_short_name.up.sql` makes it and `001_short_name.down.sql` undoes it. Put the same change in `database/schema.sql`, which new installations use.

- MySQL cannot undo a half-finished table change, so keep each file to one table where possible, and back up first.
- Never edit a file after it has run on a real database. Add a new one.
- The website's own database login may not change tables. Give another login for the run:

```powershell
$env:FINTRUST_DB_USER = 'root'; C:\xampp\php\php.exe bin\migrate.php status
```

`FINTRUST_DB_PASS` holds its password, if it has one. Commands: `status`, `up`, and `down`, which undoes the newest change.
