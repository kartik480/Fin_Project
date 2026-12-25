# Recovery on a Windows PC

How to bring back version `v0.9.0` with its database, encrypted documents and key. For the Linux server use [SERVER.md](SERVER.md), steps 5 and 6.

## What you need

| Part | Where now | Without it |
|---|---|---|
| Database | `backups/20261225-v0.9.0/fintrust_india.sql` | No cases, reports or audit log |
| Encrypted documents, 8 files | `backups/20261225-v0.9.0/storage/` | Cases remain, but no original can be opened |
| Program with its history | `backups/20261225-v0.9.0/code.bundle` | |
| Fingerprints of these files | `backups/20261225-v0.9.0/SHA256SUMS` | Damage is not noticed |
| **The key, `app_key`** | `backups/20261225-v0.9.0-key/config.php` | **Documents and descriptions are lost for good. Nobody can make the key again** |

Only the documents and descriptions are encrypted. The SQL file holds readable names and amounts, so treat the whole backup as customer data.

## Finish the backup: owner, about once

Both copies are still on the same disk as the project, and the key copy is **not** encrypted. If this disk fails, everything is lost.

1. **Key.** Open the file below. Save the value of `app_key` in your password manager, exactly as written. Do not send it by chat or email.

   ```powershell
   notepad "D:\FinTrustAI Project\backups\20261225-v0.9.0-key\config.php"
   ```

2. **Data.** Copy the other folder to an **encrypted** external disk. Replace `E:` with its letter.

   ```powershell
   robocopy "D:\FinTrustAI Project\backups\20261225-v0.9.0" "E:\fintrust-20261225-v0.9.0" /E
   ```

3. Never put the key on that disk. Whoever finds both can read everything.
4. A second trusted person should know where both are.

## Recover

You need PHP and MariaDB (XAMPP), Git, and for new uploads Poppler and Tesseract, which are not in the backup. **Never restore over a working system:** use a new folder and a new database. The examples use `E:` for the backup and `D:\FinTrust-restored` for the new folder.

**1. Check that the files are whole.**

```powershell
Set-Location "E:\fintrust-20261225-v0.9.0"
```

```powershell
$bad = Get-Content SHA256SUMS | Where-Object { $h, $f = $_ -split ' \*| {2}', 2; (Get-FileHash $f).Hash -ne $h }; if ($bad) { $bad } else { 'All files are whole' }
```

**2. Bring back the program.**

```powershell
git clone --branch v0.9.0 "E:\fintrust-20261225-v0.9.0\code.bundle" "D:\FinTrust-restored"
```

**3. Bring back the encrypted documents.**

```powershell
Copy-Item "E:\fintrust-20261225-v0.9.0\storage\*.bin" "D:\FinTrust-restored\storage"
```

**4. Bring back the database** into a new, empty one.

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -p -h 127.0.0.1 -e "CREATE DATABASE fintrust_restored CHARACTER SET utf8mb4"
```

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -p -h 127.0.0.1 fintrust_restored -e "source E:/fintrust-20261225-v0.9.0/fintrust_india.sql"
```

**5. Make the website's own database login.** Open the database program, then type the two lines with a new password:

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -p -h 127.0.0.1
```

```sql
CREATE USER 'fintrust_restored'@'localhost' IDENTIFIED BY 'NEW-PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE ON fintrust_restored.* TO 'fintrust_restored'@'localhost';
```

**6. Reconnect the key.** Copy `config.sample.php` to `config.php` in the new folder and fill in:

| Setting | Value |
|---|---|
| `db` | Database, login and password from steps 4 and 5 |
| `app_key` | **The saved key, exactly.** Never make a new one |
| `storage_dir` | The new `storage` folder |
| `poppler_dir`, `tesseract_dir` | Where these programs are on this PC |

If you use the old `config.php` instead, change `storage_dir`: it holds the full path of the old folder.

**7. Prove it before anyone uses it.**

```powershell
Set-Location "D:\FinTrust-restored"; C:\xampp\php\php.exe bin\check-data.php
```

```powershell
C:\xampp\php\php.exe bin\migrate.php status
```

Expect "All of it is whole" and "0 change(s) waiting". The check opens every document with the key, and tests every report and the audit log. It prints counts only. Then sign in and open one case.

## If the check reports problems

| Message | Likely cause |
|---|---|
| Everything fails at once: documents, descriptions, reports and audit log | Wrong `app_key`. Change nothing else; find the right key |
| Only some documents cannot be opened | These files are missing or damaged. Copy them again from another backup |
| "Audit log broken" and all else is whole | An entry was changed. Keep this copy as evidence and use another backup |

**If the key may have been seen by others,** do not simply replace it: old data would become unreadable. The program has no tool for changing the key yet.

## Tested on 25 December 2026

From these backup files alone, in a new folder and on a second, empty MariaDB server on this PC:

| Check | Result |
|---|---|
| Fingerprints, program, database, documents, key | Restored without error |
| `bin/check-data.php` | 8 documents, 8 reports and the audit log: "All of it is whole" |
| Start page, sign-in page, report check page | Open (code 200) |
| Same check with a wrong key | All 8 documents, the descriptions, 8 reports and the audit log reported as problems |

The restored copy was removed afterwards. **Not tested:** another PC, signing in, new uploads in the restored copy, and a copy on an external disk. The settings were changed by a small script, not by hand as in step 6.

Repeat this test every three months, and before the first customer.
