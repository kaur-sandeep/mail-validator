# MailGauge

MailGauge is an original Laravel 12 email-checking application with session authentication, account recovery/profile updates, a database-backed dashboard, single and bulk verification workflows, exports, API keys/endpoints, credit accounting, list insights, and an admin console.

Verification is intentionally conservative: SMTP mailbox acceptance, spam-trap intelligence, and catch-all probing are not currently performed. A positive DNS result is not enough to label a mailbox `Clean`; those cases remain `Unknown`. The disposable-domain list is configurable and is not comprehensive.

## Requirements

- PHP 8.2 or newer with `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `xml`, and `zip` enabled
- Composer 2
- Node.js 20+ and npm
- MySQL 8.0+ or MariaDB 10.6+

In XAMPP, enable required extensions in `C:\xampp\php\php.ini` (remove the leading semicolon from entries such as `extension=pdo_mysql`, `extension=mbstring`, and `extension=zip`), then restart Apache and open a new terminal. Laravel Excel/PhpSpreadsheet requires ZIP for XLS/XLSX support.

## Local setup with XAMPP

1. Start Apache and MySQL from the XAMPP Control Panel.
2. Create a database named `mailgauge` in phpMyAdmin, using `utf8mb4`.
3. Install dependencies and prepare the environment:

   ```powershell
   composer install
   Copy-Item .env.example .env
   php artisan key:generate
   ```

   If `.env` already exists, edit it instead of replacing it. Set `APP_URL`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` to match your local environment. Do not commit `.env`.
4. Build assets, migrate, and seed the Starter plan and optional administrator:

   ```powershell
   npm install
   npm run build
   php artisan migrate
   php artisan db:seed
   ```

   To create an administrator, set `ADMIN_NAME`, `ADMIN_EMAIL`, and a strong `ADMIN_PASSWORD` in `.env` before running the seeder. With those values empty, no administrator account is created.
5. Run the app and queue worker in separate terminals:

   ```powershell
   php artisan serve
   ```

   ```powershell
   php artisan queue:work --tries=3 --timeout=120
   ```

   The site is available at `http://127.0.0.1:8000`. During frontend work, use `npm run dev` in another terminal instead of `npm run build`.
6. Run automated tests with `php artisan test`.

For local scheduled cleanup, run `php artisan schedule:work` in another terminal. Production should invoke `php artisan schedule:run` once per minute. Completed and inactive list source uploads are deleted after 30 days; saved verification rows remain.

Password-reset messages use Laravel's configured mailer. For local development, the default `MAIL_MAILER=log` writes reset links to `storage/logs/laravel.log`; configure a real SMTP provider for deployment.

## Configuration

- `VERIFICATION_SIGNUP_CREDITS` controls the one-time new-account allowance.
- `VERIFICATION_UPLOAD_MAX_KB` is the maximum accepted upload size.
- `VERIFICATION_CHUNK_SIZE` controls spreadsheet read chunk size.
- `VERIFICATION_SMTP_TIMEOUT` reserves the timeout for a future SMTP probe; SMTP is currently not run.
- `VERIFICATION_DISPOSABLE_DOMAINS` is a comma-separated local blocklist, not an external or complete reputation feed.

Queue work uses Laravel's database queue by default. Production deployments should run a supervised queue worker, set `APP_DEBUG=false`, use HTTPS, configure a real mailer, and rotate the application key only before real user data is stored. The automated suite uses SQLite; run the migrations against your MySQL instance before deployment.

## Publish to GitHub

Create an empty repository on GitHub (do not initialize it with a README, license, or `.gitignore`). From this project directory, run:

```powershell
git init -b main
git add .
git status
git commit -m "Initial MailGauge application"
git remote add origin https://github.com/YOUR-ACCOUNT/YOUR-REPOSITORY.git
git push -u origin main
```

Replace the remote URL with the one shown by GitHub. Before pushing, confirm `git status` does not list `.env`, credentials, or user uploads. `.env`, `vendor`, `node_modules`, and runtime storage are ignored by Git. For future updates, use `git add`, `git commit`, and `git push` as usual.

The included GitHub Actions workflow installs PHP/Node dependencies, builds the frontend, and runs the test suite for pushes and pull requests to `main`. GitHub does not receive your local `.env`; add production configuration under **Settings → Secrets and variables → Actions** in your deployment workflow/provider.

## Current implementation boundary

Implemented workflows include registration/login/logout, password reset, profiles, DB-derived dashboard counts, single checks, private CSV/XLS/XLSX/TXT uploads, column mapping, chunked queue processing, persisted progress/retries, duplicate-aware credit billing, searchable/filterable result rows, CSV/XLSX/JSON exports, API key generation/revocation, single/bulk API checks, API usage logs, admin user/credit/list/plan/job/log views, and data-derived list insights. API details are in `docs/api.md`.

Not implemented: SMTP mailbox probing, external spam-trap/reputation feeds, catch-all probing, subscription billing/renewals, automatic credit grants on plan renewal, and a comprehensive admin user lifecycle. These checks are reported as unknown or not checked; no mailbox deliverability guarantee is made. XLS/XLSX processing requires PHP ZIP enabled.
