# Running Milestone

How to set up, start, back up and restore the application, and what must keep running (NFR-21, 22, 46, 48, 49).

## What it needs

- PHP 8.5 with `pdo_mysql`, `mbstring`, `fileinfo`, `openssl` and `zip`, Composer, and Node 20 or later
- MySQL 8. MariaDB isn't supported.
- Python 3 with the packages in `risk_service`, for Risk Radar ([risk-radar.md](risk-radar.md))
- Mailpit, for the test inbox
- Optional: Ollama, Chroma and `pdftotext`, for the course assistant ([assistant.md](assistant.md))

## Set up or update

Run these in the project folder, in this order. They are safe to repeat.

```powershell
composer install
npm ci
npm run build
php artisan migrate
php artisan config:clear
```

For a new installation, first copy `.env.example` to `.env`, run `php artisan key:generate`, create the `milestone` database and fill in the `DB_` values. `php artisan db:seed` adds the demonstration accounts and projects. Don't seed a database that has real data.

Back up the database before an update. If an update goes wrong, check out the previous commit, run the steps again and restore the backup.

Two MySQL settings must be at least 64 MB for 25 MB files: `max_allowed_packet` for the server, and the same option for `mysqldump`. PHP needs `upload_max_filesize=25M` and `post_max_size=270M`.

## Private GitHub repositories

Teams can connect public repositories without any setup. For private ones, Milestone has to be registered on GitHub once, as a GitHub App that can only read.

On a development computer, sign in as the Admin, open System and press Set up under Private GitHub repositories. GitHub opens with everything filled in, and the settings are saved in `.env`. If you use `php artisan config:cache`, run it again afterwards.

On a server, register the app at `https://github.com/settings/apps/new` with:

- Callback URL: `https://<your address>/github/callback`
- Setup URL: `https://<your address>/github/installed`, with Redirect on update turned on
- Webhook: off
- Repository permissions: Contents, read-only
- Where it can be installed: any account

Then set `GITHUB_APP_SLUG` (the last part of the app's public link), `GITHUB_APP_CLIENT_ID`, `GITHUB_APP_CLIENT_SECRET` and `GITHUB_APP_PRIVATE_KEY` (the `.pem` file, base64 encoded on one line). Keep them out of Git.

Milestone stores no one's GitHub access. It keeps the installation number of a connected repository, which is useless without the private key. To stop access, uninstall the app on GitHub under Settings, Applications.

## What must keep running

`scripts/start-phase2.ps1` starts the website, default queue worker, scheduler, Risk Radar and Mailpit. Start the optional assistant separately with `scripts/start-assistant.ps1`. MySQL must already be running. By hand, these are:

| Process | Command | If it stops |
| --- | --- | --- |
| Website | `php artisan serve`, or the web server | Nobody can use Milestone. |
| Queue worker | `php artisan queue:work --tries=5 --timeout=120` | Emails and other background jobs wait. |
| Assistant worker (optional) | `scripts/start-assistant.ps1` ([setup](assistant.md)) | Approved documents wait to be indexed; existing indexed sources remain searchable while Ollama and Chroma are available. |
| Scheduler | `php artisan schedule:work`, or `php artisan schedule:run` every minute | No reminders, team locks, overdue flags, risk updates or backups. |
| Risk service | `python risk_service/server.py` | Risk Radar says the service is unavailable. |
| Mailpit | port 1025 for mail, http://127.0.0.1:8025 to read it | Emails are retried, then listed as failed. |

Restart the queue worker after every update with `php artisan queue:restart`.

The Admin page **System** (`/admin/system`) shows the database, the last backup, the scheduler, the queue, failed jobs, email and recent errors. The scheduler shows as stopped when it hasn't run for a few minutes.

## Scheduled work

| When | Command | What it does |
| --- | --- | --- |
| Every minute | `calendar:remind` | Sends personal calendar reminders |
| Every 15 minutes | `teams:lock` | Locks teams at the deadline and places the remaining students |
| Every 15 minutes | `tasks:overdue` | Flags overdue tasks and tells the assignee and leader |
| Every 15 minutes | `academic:refresh-risk` | Updates risk estimates |
| Every 15 minutes | `assistant:sync` | Indexes changed course materials |
| Hourly | `academic:remind` | Sends deadline reminders 3 days and 1 day before |
| Hourly | `github:refresh` | Reads the commits of teams that opted in (needs the queue worker; students can also press Update now) |
| Daily at 02:00 | `db:backup` | Backs up the database |

## Backups

`php artisan db:backup` writes the whole database, including uploaded files, to `storage/app/backups`. The seven newest daily backups and the four newest weekly ones are kept; older ones are deleted.

- `BACKUP_PATH` in `.env` moves the folder. Put it on another disk, and let only the administrator's account read it: a backup has every grade and file in it.
- `MYSQLDUMP_PATH` and `MYSQL_PATH` point at the MySQL programs when they aren't on the `PATH`.

## Restore

Restoring replaces everything in the database named in `.env`.

1. Stop the queue worker and the scheduler, then run `php artisan down`.
2. Run `php artisan db:restore` and pick a backup.
3. Run `php artisan migrate`.
4. Run `php artisan up`, then start the worker and the scheduler again.

### Restoration test

Do this once before the final submission (NFR-22), and write the result in the table. Use a second, empty database, so the real one isn't touched.

1. Run `php artisan db:backup`.
2. Create a database called `milestone_restore_test`.
3. In one terminal, point Milestone at it and restore:

```powershell
$env:DB_DATABASE = 'milestone_restore_test'
```

```powershell
php artisan db:restore
```

4. In the same terminal, run `php artisan serve --port=8010`. Sign in, open a project and download a submitted file.
5. Close that terminal and delete the test database.

| Date | Backup | Done by | Result |
| --- | --- | --- | --- |
| Not done yet | | | |

## HTTPS

The local demonstration runs on `127.0.0.1` without HTTPS. Anywhere else, use a web server with TLS 1.2 or later, and set in `.env`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-address
SESSION_SECURE_COOKIE=true
```

Milestone then also tells browsers to use HTTPS only.

## Logs

Errors and events go to `storage/logs`, one file a day, deleted after 90 days (`LOG_DAILY_DAYS`). They don't contain the assistant's questions and answers. The audit log is kept in the database, can't be edited, and isn't part of this rotation.

## Measuring speed

NFR-01, 02, 04 and 06 are measured with 500 students, 20 professors, 50 projects and 20 people at once. Use a separate, empty MySQL database and the same kind of web server as the demonstration. `php artisan serve` answers one request at a time, so its times come out too high.

1. Create an empty database, point `DB_DATABASE` at it, and run `php artisan migrate`.
2. Run `php artisan db:seed --class=AcceptanceSeeder`.
3. Start Milestone with the same `DB_DATABASE`.
4. Run `php artisan acceptance:measure --url=http://127.0.0.1:8001`.

| Date | Computer | NFR-01 | NFR-02 | NFR-04 |
| --- | --- | --- | --- | --- |
| 2026-12-18 | Development computer, SQLite, 2 rounds (not MySQL) | 1.57 s | 1.85 s | 20 of 20 in 8.4 s |

## Security updates

Run these monthly and before a release (NFR-18):

```powershell
composer audit
npm audit
```

## A lost two-factor device

Sign in with one of the recovery codes shown when two-factor sign-in was set up, then set it up again from Profile.
