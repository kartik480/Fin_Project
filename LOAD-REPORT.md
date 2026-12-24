# Load report: how many uploads can one server handle?

Measured on 24 December 2026 with `tests/load.php`, invented statements and an empty throwaway database.

> **This ran on the developer's PC. The real server will differ.** It will have fewer processors, and also Nginx, HTTPS and ClamAV, which were not part of this test. Run the test again there before you promise a number.

## Answer

| Question | Answer |
|---|---|
| Most finished cases on this PC | **284 a minute**, with 10 people at once |
| First limit reached | **Processing power.** At 10 people all 8 PHP processes were usually busy and the processor averaged 81% (highest 95%). 20 people finished no more; they only waited longer |
| Safe daily volume, this PC | **39,000 cases a day** of processing. Its free disk space (47 GB) would be full in about 6 days at that rate |
| Safe daily volume, planned server | **Not measured.** Start with at most **150 a day**: its disk fills long before its processors are busy. See [below](#planned-server) |
| Faults found in the program | None. No program code was changed |

## Machine

| Part | Value |
|---|---|
| Processor | Intel Core i7-11800H, 8 cores, 16 threads, on mains power |
| Memory and disk | 15.6 GB, about 4 GB free at the start; NVMe SSD |
| System | Windows 11, PHP 8.2.12, MariaDB 10.4.32 with its small XAMPP settings (16 MB buffer) |
| Website | 8 PHP processes, the number in `deploy/php-pool.conf`; further uploads wait in one queue |
| Other programs | Chrome, Claude, WPS and Windows Defender were running. Processor and memory figures are for the **whole PC** |

## Numbers

Each person uploads again as soon as the answer comes, with no pause. Real people are slower, so "10 people" here means 10 uploads at the same moment, not 10 staff. Each round took 5 minutes.

| People at once | 1 | 5 | 10 | 20 |
|---|---|---|---|---|
| Uploads | 256 | 1,029 | 1,426 | 1,327 |
| **Finished cases a minute** | 51 | 205 | **284** | 264 |
| Typical time (half are faster) | 1.0 s | 1.2 s | 1.8 s | 4.2 s |
| Slowest 5% took at least | 4.2 s | 4.9 s | 6.1 s | 8.7 s |
| Longest | 4.6 s | 6.3 s | 8.9 s | 11.0 s |
| Typical wait for a free PHP process | 0 s | 0 s | 0.3 s | 2.7 s |
| Errors | 0 | 0 | 0 | 0 |
| Processor, average / highest | 23% / 35% | 63% / 74% | 81% / 95% | 85% / 99% |
| Free memory, start / lowest | 4.2 / 4.1 GB | 4.3 / 3.0 GB | 3.3 / 2.5 GB | 2.7 / 2.1 GB |

Typical work for one file, without waiting:

| File | 1 person | 20 people |
|---|---|---|
| PDF | 1.0 s | 1.6 s |
| Excel or CSV | 0.1 s | 0.2 s |
| Scan, 2 pages | 4.2 s | 6.0 s |

- The files: 36 PDFs, 18 Excel or CSV files and 6 scans, in the style of three banks, with 60, 150 or 300 transactions (scans 60). Each was used many times, in the order 70% PDF, 20% Excel or CSV, 10% scans.
- 20 people finished 7% fewer cases than 10. I did not find out why. Heat, other programs and more saved cases are possible.
- Free memory was lower at the start of the later rounds. Afterwards no test process was left and the database used 221 MB, while other programs used several GB. It does not look like a leak in the program, but this test cannot rule out a slow one.

## Checks after each round

All passed in all four rounds, for 4,038 cases:

| Check | How |
|---|---|
| No case lost | Every upload answered with a case is in the database, with all its transactions. Scans may miss up to 10% of rows, because text recognition is not perfect |
| No case doubled | One case, one report, one stored file and one audit entry for each upload |
| Audit chain intact | Every entry recalculated, and `bin/check-data.php` opened every file and report |
| No temporary files left | The test website's own temporary folder was empty |
| No hidden errors | No PHP warning or error in the website's logs |

All cases belonged to one customer, which is the hardest case for the audit chain: every upload waits for the same chain.

## How the safe daily volume was worked out

1. Take the full-load result with the longest queue, not the best one: 264 a minute.
2. Use only half, so that peaks, updates and slow files have room: 132 a minute. That is well below the 205 a minute this PC reached at 63% processor use.
3. Assume the busiest hour brings 20% of a day's uploads. **This is an assumption.** Replace it with the lender's own figure.
4. 132 × 60 ÷ 20% = 39,600, rounded down to **39,000 a day**.

## Planned server

The guide in [SERVER.md](SERVER.md) plans 4 processors, 8 GB memory and an 80 GB disk. These are **calculations, not measurements**.

**Processors.** This PC has 16 threads, four times as many. A quarter of 39,000 is about 9,700 a day, and ClamAV will lower that.

**Disk. This is the real first limit.** One case of this mix takes about 193 KB: 103 KB for its file and 90 KB in the database, measured on 30 invented cases. Real scans are often larger. `deploy/backup.sh` also saves a full copy every night on the same disk and keeps about 15 of them.

| For each daily upload, after 90 days | Space |
|---|---|
| Files and database: 193 KB × 90 | 17 MB |
| The same plus 15 backups | about 280 MB |
| Uploads a day that fit in 50 GB | **about 180, so start with at most 150** |

Files leave after `retention_days` (90), but cases stay in the database, so the space needed keeps growing after that. Backups may be a little smaller than calculated.

## Proposals, not done

1. **Keep backups off the server's own disk**, or keep only 2 there and the rest in S3. This raises the disk limit about five times. It is a small change to `KEEP_DAYS`, once the copies in S3 are proven.
2. **Run this test on the real server** before the first customer, and add Nginx, HTTPS and ClamAV to it then.
3. **A background queue** is not needed for these numbers. Consider it if more than about 8 uploads arrive at the same moment for long periods.

## Not tested

A real server, MySQL 8 under load, ClamAV, Nginx, HTTPS, the API, reviewers working at the same time, large or many-page scans, phone photos, a database that already holds many thousands of cases, and runs longer than 5 minutes.

## Run it again

Needs an **empty** MySQL or MariaDB database. It refuses the database in `config.php` and any database that has tables, and empties its own afterwards. It takes about 22 minutes and writes `tests/load-results.json`.

```powershell
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE fintrust_load CHARACTER SET utf8mb4"
$env:FINTRUST_TEST_DSN = 'mysql:host=127.0.0.1;port=3306;dbname=fintrust_load;charset=utf8mb4'
$env:FINTRUST_TEST_USER = 'root'
C:\xampp\php\php.exe -d extension=zip tests\load.php
```
