# Deploying USIMS

USIMS is one Laravel API and one React single-page app served from the same host name, so the
browser keeps one origin and Sanctum session cookies work without cross-site settings. Files for
this guide are in `deploy/`.

## What the server needs

| Part | Version | Notes |
| --- | --- | --- |
| Linux | Ubuntu 24.04 LTS or similar | One VM is enough to start; see "Scaling" |
| PHP-FPM | 8.3+ | Extensions: `pdo_pgsql`, `mbstring`, `intl`, `zip`, `xml`, `curl`, `bcmath`, `gd`, `redis` (if Redis is used) |
| PostgreSQL | 16 | `pg_dump` and `pg_restore` of the same major version on the app server for backups |
| nginx | 1.24+ | `deploy/nginx/usims.conf` |
| Node | 22 | Only to build the web app; not needed at run time |
| Composer | 2 | |
| Redis | 7 (optional) | Faster queue and cache; the database drivers work without it |
| SMTP relay | | Required for password reset, applicant email verification and notices |

## First installation

```bash
# 1. Code, owned by the deploy user, readable by www-data
sudo mkdir -p /srv/usims && sudo chown "$USER":www-data /srv/usims
git clone https://github.com/<your-org>/usims.git /srv/usims
cd /srv/usims

# 2. Database (as the postgres user)
sudo -u postgres createuser --pwprompt usims
sudo -u postgres createdb --owner=usims usims

# 3. API
cd backend
cp ../deploy/env.production.example .env      # fill in every blank value
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force                   # configuration only: permissions, roles, default
                                              # policies and templates. Demo data loads only in APP_ENV=local.
php artisan config:cache && php artisan route:cache && php artisan event:cache
sudo chown -R www-data:www-data storage bootstrap/cache

# 4. Web app
cd ../frontend
npm ci && npm run build                       # writes frontend/dist

# 5. Web server and background services
sudo cp ../deploy/nginx/usims.conf /etc/nginx/sites-available/usims.conf    # edit host name and paths
sudo ln -s /etc/nginx/sites-available/usims.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo cp ../deploy/systemd/usims-queue.service ../deploy/systemd/usims-scheduler.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now usims-queue usims-scheduler

# 6. Backups directory on a separate disk
sudo mkdir -p /var/backups/usims && sudo chown www-data:www-data /var/backups/usims && sudo chmod 700 /var/backups/usims
```

Then create the first administrator (there is no default password in production):

```bash
cd /srv/usims/backend
php artisan tinker
>>> $p = app(App\Modules\Identity\Services\PersonService::class)->create(['surname' => 'Surname', 'first_name' => 'First', 'email' => 'ict.admin@example.edu']);
>>> $u = App\Modules\Identity\Models\User::create(['person_id' => $p->id, 'name' => 'First Surname', 'email' => 'ict.admin@example.edu', 'password' => 'a long temporary password', 'status' => 'active']);
>>> App\Modules\Identity\Models\RoleGrant::create(['user_id' => $u->id, 'role_id' => App\Modules\Identity\Models\Role::where('code', 'system_admin')->value('id'), 'scope_type' => 'global', 'starts_at' => now(), 'reason' => 'Initial administrator']);
```

Sign in, change the password through "Forgot your password?", and continue with
`docs/ADMIN_GUIDE.md` (institution set-up).

## Checks before go-live

1. `php artisan usims:health` prints no `FAIL`. In the app, Administration > System health shows the
   same checks: database, queue worker, scheduler heartbeat, storage, latest backup, email and
   integrations.
2. `php artisan usims:backup` succeeds, and a restore into a scratch database works (see
   `docs/OPERATIONS.md`).
3. Send yourself a password reset and confirm the email arrives (proves SMTP and the queue worker).
4. `curl -I https://usims.example.edu/` shows the HSTS, CSP and `X-Frame-Options` headers;
   `curl -I https://usims.example.edu/api/v1/health` returns 200 with `Cache-Control: no-store`.
5. `APP_DEBUG=false`, `APP_ENV=production`, `SESSION_SECURE_COOKIE=true`.
6. Integrations you plan to use are configured and their "Check connection" passes
   (`docs/INTEGRATIONS_SETUP.md`). Payment gateways must pass a sandbox payment before live keys.
7. Every demo account is absent (`select email from users where email like '%@usims.test'`
   returns nothing).

## Updating to a new release

```bash
cd /srv/usims
php backend/artisan down --render="errors::503"     # optional for schema-heavy releases
php backend/artisan usims:backup                     # always back up first
git fetch && git checkout <release-tag>
cd backend && composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan event:cache
php artisan queue:restart
cd ../frontend && npm ci && npm run build
php ../backend/artisan up
```

Migrations only add tables and columns or create triggers; history tables are never rewritten. To
roll back a release, restore the backup taken just before it and check out the previous tag.

## Security notes

- Secrets live only in `backend/.env` on the server (mode 600, owned by the deploy user, readable
  by www-data). Never commit them; rotate any key that leaks.
- PostgreSQL listens on localhost or a private network only.
- The API sends `Content-Security-Policy: default-src 'none'`, `no-store` caching and HSTS on HTTPS
  (`SecurityHeaders` middleware); nginx adds the web app's CSP.
- Sign-in is rate limited per account and address; password reset links work once and expire in
  60 minutes; every sign-in attempt is logged (Administration > Audit trail).
- Database triggers stop changes to approved results, awards, transcripts, clearance history and
  applied staff events, even from SQL consoles.
- Report exports are recorded in the audit trail with the filters used.

## Scaling

Start with one VM (4 vCPU, 8 GB RAM) for PHP, nginx and workers, and PostgreSQL on its own VM
or a managed service. When registration week needs more, add PHP application servers behind a load
balancer, switch `QUEUE_CONNECTION`, `CACHE_STORE` and `SESSION_DRIVER` to Redis, keep one
scheduler (`onOneServer()` guards the backup), and run as many queue workers as needed.
