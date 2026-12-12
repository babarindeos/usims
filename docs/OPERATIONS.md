# Operating USIMS

Day-to-day running for the ICT team: what runs on its own, how to watch it, how to back up and
restore, and what to do when something fails.

## What runs on its own

| Job | When | What it does |
| --- | --- | --- |
| Queue worker (`usims-queue`) | Always | Sends email, pushes changes to Moodle, processes gateway callbacks |
| `usims:heartbeat` | Every minute | Lets the health page confirm the scheduler is alive |
| `lms:sync` / `lms:reconcile` | Every minute / hourly | Retries Moodle changes; queues anything Moodle missed (idle until Moodle is configured) |
| `workflow:remind` | Hourly at :15 | Escalates stages overdue past their escalation time to the fallback deciders, then reminds approvers of approvals past their stage's due time, daily while overdue |
| `finance:requery-pending` | Every 30 minutes | Asks Paystack/Remita about payments whose webhook never arrived |
| `admissions:expire-offers` | 00:30 | Lapses offers not answered by their deadline |
| `finance:late-charges` | 01:00 | Adds late charges once to open invoices past their schedule's late date |
| `usims:backup` | 02:00 | Database backup, verified, old dumps pruned |

`php artisan schedule:list` shows the full list with next run times.

## Monitoring

- **Administration > System health** (or `php artisan usims:health`, exit code 1 on failure) checks
  the database, queue backlog and failed jobs, scheduler heartbeat, storage, age of the latest
  backup, email settings and integrations. Add `usims:health` to your monitoring agent, or poll
  `GET /api/v1/health` (public, returns 200 or 503) from an uptime checker.
- **Failed jobs:** `php artisan queue:failed`, then `queue:retry <id>` or `queue:retry all` once the
  cause is fixed. Email delivery attempts are also logged per message (`notification_deliveries`).
- **Moodle:** Administration > Moodle integration lists queued, failed and dead-lettered changes.
- **Logs:** `backend/storage/logs/laravel-YYYY-MM-DD.log` with `LOG_CHANNEL=daily`. Every API
  response carries an `X-Request-Id` header; the same id is in the audit trail.
- **Audit trail:** Administration > Audit trail records changes to sensitive records, sign-ins,
  approvals, report exports and password resets.

## Backups

`php artisan usims:backup` writes `usims-YYYYMMDD-HHMMSS.dump` (PostgreSQL custom format, file mode
600) to `BACKUP_PATH`, confirms `pg_restore --list` can read it and that it holds table data, and
deletes dumps older than `BACKUP_KEEP_DAYS` (default 14).

The backup protects against mistakes and corruption, not against losing the server. Copy the
directory off the server every night, for example:

```bash
# /etc/cron.d/usims-offsite  (after the 02:00 backup)
30 3 * * * www-data rsync -a --delete /var/backups/usims/ backup@offsite.example.edu:/backups/usims/
```

Keep at least one copy the application server cannot delete (a different account, object storage
with versioning, or tape). Uploaded documents live in `backend/storage/app`; back that directory
up the same way.

## Restoring

Practise this every term. This exact procedure was tested during development: a dump was restored
into a scratch database and its users and results counted.

```bash
# 1. Restore into a new database first and check it
sudo -u postgres createdb --owner=usims usims_restore
pg_restore --no-owner --role=usims --dbname=usims_restore /var/backups/usims/usims-20270101-020000.dump
psql usims_restore -c "select count(*) from users; select count(*) from student_results;"

# 2. To replace production: stop writers, swap databases, start again
cd /srv/usims/backend && php artisan down
sudo systemctl stop usims-queue usims-scheduler
sudo -u postgres psql -c "alter database usims rename to usims_before_restore;"
sudo -u postgres psql -c "alter database usims_restore rename to usims;"
php artisan migrate --force          # applies migrations newer than the backup, if any
sudo systemctl start usims-queue usims-scheduler
php artisan up
```

Keep `usims_before_restore` until you are sure, then drop it. Payments verified with a gateway
after the backup time can be recovered with the gateway requery; anything else entered after the
backup must be entered again.

## Load testing

Run this on a staging copy (built the same way as production, with a copy of production data and
the test accounts below), never on production. Registration week and result publication are the
peaks to test.

1. Create test student accounts on staging and list them in a file, one `email,password` per line.
   Remove them afterwards.
2. From a machine outside the server (so the server is not also generating the load):

   ```bash
   node deploy/loadtest/usims-load.mjs --base https://usims-staging.example.edu --accounts accounts.csv \
        --users 300 --duration 900 --login-rate 25 --confirm-staging
   ```

   Each virtual user signs in once, paced by `--login-rate` per minute, then reads registration,
   fees, notifications, results and examinations with 1 to 3 seconds between requests. It changes
   nothing.
3. Read the table it prints and keep the JSON file it writes (`loadtest-<time>.json`): requests per
   second, error rate and p50, p95 and p99 per page. Watch System health while it runs.

Sign-in is limited per address (`LOGIN_LIMIT_PER_ADDRESS`, default 30 a minute). Keep `--login-rate`
below it, or run from several machines. If students reach USIMS from behind one campus address,
raise that limit for the real registration week as well; do not turn limits off.

## Common problems

| Symptom | Likely cause | Fix |
| --- | --- | --- |
| Emails not arriving | Queue worker stopped or SMTP wrong | `systemctl status usims-queue`; health page Email check; `queue:failed` |
| "Scheduler: last ran N minutes ago" | `usims-scheduler` stopped | `systemctl restart usims-scheduler` |
| Backups check fails | Disk full or `pg_dump` version mismatch | Free space; install the PostgreSQL client matching the server |
| 419 errors after sign-in | `SANCTUM_STATEFUL_DOMAINS` or `SESSION_DOMAIN` wrong | Set both to the public host name, `php artisan config:cache` |
| Wrong client IPs in logs | Proxy not trusted | Set `TRUSTED_PROXIES` |
| Payments stuck pending | Webhook URL not set at the gateway | Set it (see `docs/INTEGRATIONS_SETUP.md`); requery runs every 30 minutes |

## Data rules worth knowing

- Approved results, degree awards, transcripts, clearance history and applied staff events are
  protected by database triggers. Corrections go through the amendment workflows, which keep the
  earlier version.
- Status changes and identifiers are appended, never overwritten. Do not edit tables by hand; if a
  correction is unavoidable, record why in the audit trail and take a backup first.
