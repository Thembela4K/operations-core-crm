# Launching the Datamatics Eswatini CRM

Two things are called "launch" here: **starting it on this machine** (daily use) and
**putting it on the internet** for staff. Both are below.

---

## 1. Start it on this machine (daily)

The CRM runs locally at **http://127.0.0.1:8000** with its own MariaDB database.

```
dev\START-CRM.cmd      start MySQL + the PHP server
dev\STATUS-CRM.cmd     check whether both are up
dev\STOP-CRM.cmd       shut them down at the end of the day
```

Nothing survives a reboot, so run `START-CRM.cmd` once each morning.

**Sign in**

| Account | Username | Notes |
|---|---|---|
| System Administrator | `admin@localhost.test` | Business Admin — no Finance access |
| Samkelo Oneal | `samkelo.oneal` | MIS Department |
| Director | see Admin → Users | Approves requisitions, leave, quotations |
| Front Desk | see Admin → Users | Owns invoices, expenses, debtors |

If the browser shows a connection error after starting: `STOP-CRM.cmd` then
`START-CRM.cmd` again — that clears a stale PHP process holding port 8000.

---

## 2. Put it on the internet (Hostinger, cPanel)

Colleagues cannot reach `127.0.0.1`. For that you need a real host. These are the
steps for Hostinger shared hosting; any cPanel host is the same shape.

### What you need first

- Hosting plan that supports **PHP 8.4** and **MySQL 8 / MariaDB 10.4+**
- Composer available (Hostinger has it in the terminal / SSH)
- A subdomain, e.g. `crm.datamatics.co.sz`
- The repository: `https://github.com/Thembela4K/operations-core-crm`, branch `codex/samkelo`

### Step 1 — the database

In cPanel → **MySQL Databases**:

1. Create a database, e.g. `datamatics_crm`
2. Create a user with a strong password and **grant all privileges** on it
3. Note the host (usually `localhost`), database name, user and password

### Step 2 — upload the code

Preferred (keeps Git history, makes updates easy):

```
cd ~/domains/crm.datamatics.co.sz
git clone https://github.com/Thembela4K/operations-core-crm.git app
cd app
git checkout codex/samkelo
```

Without SSH: build a zip locally that **excludes** `node_modules`, `vendor` and
`.env`, upload it, extract into `app/`.

### Step 3 — point the domain at `public/`

This is the step people get wrong. The web root must be the `public` folder, never
the project root — otherwise `.env` and the database dump become downloadable.

In cPanel → **Domains** → set the document root to:

```
/home/USER/domains/crm.datamatics.co.sz/app/public
```

If the host will not let you change the document root, use a small `public_html/index.php`
that requires `../app/public/index.php` — but the clean fix is the document root.

### Step 4 — install dependencies and configure

```
cd ~/domains/crm.datamatics.co.sz/app
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```dotenv
APP_NAME="Datamatics Eswatini"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://crm.datamatics.co.sz

DB_CONNECTION=mysql
DB_HOST=localhost
DB_DATABASE=datamatics_crm
DB_USERNAME=datamatics_user
DB_PASSWORD=...

MAIL_MAILER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_ENCRYPTION=ssl
MAIL_USERNAME=it@datamatics.co.sz
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=it@datamatics.co.sz
MAIL_FROM_NAME="Datamatics Eswatini"

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
```

`APP_DEBUG=false` matters: with it on, users see stack traces — including SQL and
paths — when something breaks.

### Step 5 — database, storage, assets

```
php artisan migrate --force
php artisan db:seed --force          # departments, holidays, the admin account
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Then build the front-end assets (Vite) — either locally and upload `public/build`,
or on the server if Node is available:

```
npm ci && npm run build
```

Change the seeded admin password immediately after first sign-in.

### Step 6 — the scheduled jobs

Attendance reminders, leave reminders and tender-deadline mail run on Laravel's
scheduler. Add one cron entry in cPanel → **Cron Jobs**, every minute:

```
* * * * * cd /home/USER/domains/crm.datamatics.co.sz/app && php artisan schedule:run >> /dev/null 2>&1
```

Without it the reminders never go out — nothing crashes, they just stay silent.

### Step 7 — file permissions

```
chmod -R 775 storage bootstrap/cache
```

### Step 8 — HTTPS

In cPanel → **SSL/TLS Status**, run AutoSSL for the subdomain, then force HTTPS.
Sign-in posts passwords, so plain HTTP is not acceptable.

### Step 9 — prove it works

Sign in as the admin and check, in order:

- [ ] Dashboard loads; the meetings/holidays panel appears
- [ ] Clients → New Client saves
- [ ] Requisitions → New: project and supplier fields save
- [ ] Tenders → New: upload a document, assign a department
- [ ] Week Plan → Year Plan → add an item
- [ ] Suppliers → Equipment → add a computer
- [ ] Forgot password sends a code to a real mailbox
- [ ] Sign in as a director: Finance visible, Users visible, no supplier register
- [ ] Sign in as IT: Equipment and suppliers visible, no Finance

### Step 10 — backups

cPanel → **Backup**: schedule weekly home-directory backups **and** a daily database
dump. The database holds the work; the files hold the uploaded documents. You need both.

---

## Order of operations on day one

1. Deploy and sign in as admin
2. Change the admin password
3. Configure SMTP and send one test invitation (Admin → Users → invite)
4. Create the real staff accounts with their real email addresses
5. Confirm each role sees what it should (matrix below)
6. Point `crm.datamatics.co.sz` at it and send the link to staff

## Role summary

| | Business Admin | Director | Managing Director | Front Desk | Department user |
|---|---|---|---|---|---|
| Clients | ✅ | ✅ | view | ✅ | view |
| Finance (invoices, expenses, payroll) | ❌ | ✅ | view | ✅ | ❌ |
| Approve requisitions / leave | ❌ | ✅ | ❌ | ❌ | ❌ |
| Release requisition funds | ❌ | ❌ | ✅ | ❌ | ❌ |
| Users | add/delete | add/delete | view | staff only | ❌ |
| Suppliers & equipment | ✅ | ❌ | view | ❌ | IT only |
| Tenders | ✅ | ✅ | view | ✅ | assigned |
| Edit own account | ✅ | ✅ | ✅ | ✅ | ✅ |
