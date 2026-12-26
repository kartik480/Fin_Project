# Secure server guide

How to put the program on one Linux server for a supervised pilot. The setup files are in [deploy](deploy).

**Status:** tried on 23 December 2026 in two new Ubuntu 26.04 systems on a PC, with invented data: setup, all tests, website, backup, restore and update. **Not yet run on a real server.** Not tried: the real certificate, the internet firewall, S3 and `ALERT_URL`. **The malware scanner was added on 24 December 2026, after that trial, so its part of the setup has never run on a server.** Do not put customer data on the server until every step passes there.

## What you get

```
Internet -> Nginx (HTTPS) -> PHP, as its own account -> MySQL, on a local socket only
                                 |-> ClamAV, on a local socket, before anything else opens the file
                                 |-> Poppler and Tesseract, without any network
```

| Protection | How |
|---|---|
| Only `public/` is served, and only one program can run | `deploy/nginx.conf` |
| The website cannot change its own code | Code belongs to root |
| A file with known malware is refused before it is opened | `src/Malware.php`, `deploy/clamd.conf` |
| The website does not start without a working scanner | `deploy/php-service.conf` |
| A harmful PDF cannot call out or read backups | `deploy/php-service.conf` |
| Opened statements stay in memory, not on the disk | `deploy/php-service.conf`, `deploy/clamd-service.conf` |
| The website cannot change or delete audit entries or reports | `deploy/grants.sh` |
| Backups cannot be read on the server that makes them | `deploy/backup.sh` |
| Logs hold no search words, and are kept 180 days | `deploy/nginx.conf`, `deploy/journald.conf` |

**One server is enough for a pilot.** Uploaded files, sessions and temporary files are on its disk, so a second server needs program changes first.

## Only the public pages, on ordinary hosting

Until there is a server, the public pages can run on ordinary hosting. No PHP, database, sign-in or upload is in them, and each page says so.

```powershell
C:\xampp\php\php.exe -d extension=zip bin\export-site.php backups\deploy\website.zip contact@yourcompany.in
```

Unpack the zip in the hosting's web folder, usually `public_html`. Never upload `config.php` or `fintrust.tar` there. When the server is ready, point the domain's A records to it.

## What you need first

| Item | Suggestion |
|---|---|
| Server in India | Ubuntu 26.04 LTS, 4 processors, 8 GB memory (see [Malware scanner](#malware-scanner)), 80 GB encrypted disk. New and empty |
| Domain name | Points to the server: an A record for the name, and for `www` too if it is a main name such as `yeedifintrust.com` |
| A second computer | Holds the private backup key. Never the server |
| A safe place for `app_key` | A password manager or a secrets service. Not next to the backups |
| Two people | One to upload, another to decide |

Why Ubuntu 26.04: it comes with MySQL 8.4. [Oracle's normal support for MySQL 8.0 ended in April 2026](https://www.mysql.com/support/eol-notice.html).

## Step 1. Firewall

Allow only this, in your hosting company's firewall:

| Port | From |
|---|---|
| 443 and 80 | Everyone. Port 80 only forwards to HTTPS and renews the certificate |
| 22 | Your own address only, with a key and never a password. On AWS use Session Manager and leave it closed |

## Step 2. Copy the program

On this PC, in the project folder. Git leaves out `config.php`, `storage/` and every real statement. Replace `SERVER` with the server's name.

```powershell
git archive --format=tar -o fintrust.tar HEAD
```

```powershell
scp fintrust.tar ubuntu@SERVER:/tmp/
```

On the server:

```bash
sudo mkdir -p /srv/fintrust/app
sudo tar -xf /tmp/fintrust.tar -C /srv/fintrust/app
```

## Step 3. Set it up

```bash
sudo bash /srv/fintrust/app/deploy/setup.sh yeedifintrust.com
```

It installs the programs, downloads ClamAV's virus list, makes the accounts, database, key and settings, and gets the certificate. Certbot asks for your email address and shows its terms; reading and accepting them is your decision. The script stops at the first error and does not run twice. It also stops when the malware scanner does not find a harmless test text. If it stops half way, start again with a new empty server.

Then create your organisation and its administrator:

```bash
sudo fintrust install
```

**Now copy `app_key`** from `/etc/fintrust/config.php` to your safe place. Without it no stored document or transaction description can ever be opened again.

## Step 4. Run every test on the server

These use invented files and a throwaway database. The website's data is not touched.

```bash
cd /srv/fintrust/app
php tests/run.php
php tests/audit.php
```

Expect `0 failed` and `Unexpected results: 0`. Then the same tests on this server's MySQL:

```bash
sudo mysql -e "CREATE DATABASE fintrust_test; CREATE USER 'fintrust_test'@'localhost' IDENTIFIED BY 'CHOOSE-ONE'; GRANT ALL ON fintrust_test.* TO 'fintrust_test'@'localhost'"
FINTRUST_TEST_DSN='mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=fintrust_test;charset=utf8mb4' FINTRUST_TEST_USER=fintrust_test FINTRUST_TEST_PASS=CHOOSE-ONE php tests/run.php
sudo mysql -e "DROP DATABASE fintrust_test; DROP USER 'fintrust_test'@'localhost'"
```

If anything fails, stop and send the output to the developer.

## Step 5. Backup

On the **second computer**, make a key with a strong password. Keep the private key there and in one more safe place:

```bash
gpg --quick-generate-key "FinTrust backup" default default never
gpg --armor --export "FinTrust backup" > backup-public.asc
```

Copy only `backup-public.asc` to the server, as `/etc/fintrust/backup-public.asc`. Then make the first backup:

```bash
sudo bash /srv/fintrust/app/deploy/backup.sh
```

It must end with "is complete". From now on it runs at 02:15 each day and keeps 14 days.

**Keep a second copy away from the server.** On AWS, set `S3_BUCKET` in `/etc/fintrust/server.env` and install the `awscli` package. Elsewhere, fetch the files in `/var/backups/fintrust` from another computer each day.

## Step 6. Prove a restore

Do this before the first customer, and then every three months. On the second computer, with the same programs installed and one day's two backup files:

```bash
bash deploy/restore.sh /path/fintrust-20261223-021500 fintrust_restored /path/to/restored
```

Make a `config.php` there with the restored database, the restored `storage` folder and the saved `app_key`. Then:

```bash
FINTRUST_CONFIG=/path/to/that/config.php php bin/check-data.php
```

It opens every document and checks every report and the audit log. It prints counts, never contents. "All of it is whole" is the proof. Delete the restored copy afterwards; it is customer data.

## Step 7. Alerts

`deploy/check.sh` runs every 15 minutes. It looks at the website, the malware scanner and the age of its virus list, disk space, the age of the last good backup, and the certificate. Put the address of a "tell me when it stops calling" monitoring service in `ALERT_URL`. It is called only when all is well, so you also hear when the whole server is down. No customer data is sent.

| To see | Command |
|---|---|
| Problems found | `sudo journalctl -t fintrust-check --since today` |
| Backups | `sudo journalctl -t fintrust-backup` |
| Deleted old documents | `sudo journalctl -t fintrust-purge` |
| Visits and web errors | `sudo journalctl -t fintrust_web` |

## Step 8. Check from outside

- `http://` forwards to `https://`, and the browser shows a valid certificate.
- `https://YOUR-DOMAIN/config.php`, `/src/Db.php` and `/.git/config` all say "Page not found".
- Upload `samples/altered.pdf` as one person. It must fail at transaction 9 and wait for a second person.
- Upload `samples/altered-scan.pdf`. It must be read, not refused.
- Ask an outside company for a security test before real customers.

## Daily work

| Task | Command |
|---|---|
| Add an organisation | `sudo fintrust add-organisation` |
| Someone lost their phone and codes | `sudo fintrust reset-two-step person@example.com` |
| Erase one case for good | `sudo fintrust erase-case FT-IN-...` |
| Check all saved data | `sudo fintrust check-data` |

Security updates for Ubuntu install themselves. Restart the server once a month so that they all take effect.

### Update the program

1. Make a backup and see "is complete".
2. Copy the new `fintrust.tar` to the server and unpack it into a new folder, `/srv/fintrust/new`.
3. Run `sudo chown -R root:root /srv/fintrust/new` and `sudo chmod -R u=rwX,go=rX /srv/fintrust/new`. Then run `sudo mv /srv/fintrust/app /srv/fintrust/old`, then `sudo mv /srv/fintrust/new /srv/fintrust/app`.
4. Run `sudo fintrust migrate status`. If changes are waiting: `sudo fintrust migrate up`, then `sudo bash /srv/fintrust/app/deploy/grants.sh`. After change `001_encrypted_descriptions`, also run `sudo fintrust encrypt-descriptions`. It can be stopped and started again.
5. Run `sudo systemctl reload php8.5-fpm`, then the tests from step 4, and open one case.

Before the next update, move `/srv/fintrust/old` away.

To go back past `001_encrypted_descriptions`, first stop the website and run `sudo fintrust encrypt-descriptions undo`; otherwise the database refuses. Then: `sudo fintrust migrate down` once for each change made, swap the folders again, and reload.

## Malware scanner

[ClamAV](https://docs.clamav.net/) checks every upload before any other program opens it. `setup.sh` does all of this for you.

| Subject | What happens |
|---|---|
| Memory | ClamAV's makers advise [at least 3 GB, better 4 GB](https://docs.clamav.net/manual/Installing/Docker.html#memory-ram-requirements). Its virus list alone takes about 1.2 GB, all the time. It normally needs double that while a new list loads; `ConcurrentDatabaseReload no` avoids this |
| Server size | 8 GB should be enough for ClamAV, MySQL and PHP, which may use at most 60%. This is a calculation, **not a measurement**. Do not use less; take 16 GB if it runs short |
| While a new list loads | Uploads wait. After 60 seconds they are refused with "Try again in a few minutes" |
| Virus list | `clamav-freshclam` fetches it. The server must be able to reach the internet for this |
| Threat found | The file is refused and nothing of it is saved. The audit log gets its SHA-256 and the threat's name, as `malware_refused` |
| Scanner stopped, silent or unclear | Every upload is refused. The API answers 503, so the sender can try again |
| File over a scanner limit | Refused, never called clean. This depends on `AlertExceedsMax yes` in `deploy/clamd.conf` |
| No address in `clamd_address` | Refused under Nginx or Apache. Only PHP's own test server on a development PC accepts files, and the case then says "Malware scan: Not checked" |

| To do | Command |
|---|---|
| Prove that it works | `sudo fintrust check-scanner` |
| See why it does not | `sudo journalctl -u clamav-daemon -u clamav-freshclam --since today` |

**Limits.** It finds only threats on its list. It cannot look inside a PDF that needs a password: such a case says "Malware scan: Inconclusive" and goes to a person. Tell staff to open original files with care.

## On AWS

| Part | Use |
|---|---|
| Region | Mumbai, `ap-south-1` |
| Server | One EC2 instance. Its disk encrypted with your own KMS key |
| Access | Session Manager. No SSH port |
| Second backup copy | A private S3 bucket: public access blocked, versioning, Object Lock, KMS encryption, and a rule that deletes after 35 days |
| Rights of the server | An IAM role that may only add files to that bucket. It cannot read or delete them |
| `app_key` copy | Secrets Manager, readable by you and not by the server |
| Alarms | CloudWatch for the instance, and `ALERT_URL` |

**Not needed yet:** RDS, a load balancer, several servers, and S3 for the documents, which the program already encrypts. The audit suggested RDS. For a pilot I now suggest MySQL on the same server, because the program cannot yet force an encrypted database connection, and a local socket does not need one. If you add a load balancer later, list its addresses in `trusted_proxies`, or all visitors share one address and can lock each other out.

## Still open

| Gap | What it means |
|---|---|
| Malware scan has limits | Only known threats are found, and never inside a PDF that needs a password |
| Old reports can quote page text | Only reports sealed before 24 December 2026. They are not changed, so that their check codes keep working |
| PDF password visible for a moment | Only to accounts on this server. Give nobody else an account |
| Database change log | Holds changes for 7 days, on the encrypted disk. Descriptions in it are encrypted, except old rows that `encrypt-descriptions` changed |
| Erased cases stay in backups | For 14 days on the server and 35 in S3. Say so in the customer contract |
| One server | If it fails, the site is down until you restore. Everything since the last backup, up to a day, is lost |
| Log retention, incident reporting | 180 days is a starting point. A lawyer must confirm what applies |
