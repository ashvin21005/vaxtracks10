# VaxTrack — Project Summary

Summary of the development and deployment work done with Claude Code from 29 Nov to 2 Dec 2026
on branch `MODEL_DEVELOPMENT` (commits `6448072` → `c23c60d`).

> **This file contains no passwords, API keys or database credentials.** Keep it that way: the GitHub
> repository (`ashvin21005/vaxtracks10`) is public.

---

## 1. Goal and final outcome

**Goal:** analyse the VaxTrack Laravel app (childhood immunization system for the Tacloban City Health
Office), fix its bugs, deploy it to Azure with all data intact (including the three-year dummy dataset),
and then improve the BHW and CHO workflows.

**Outcome:**

- **Live system:** <https://vaxtracktacloban.eastasia.cloudapp.azure.com>, on one Azure VM (Ubuntu 24.04,
  Standard B2s, East Asia) running Nginx, PHP 8.3, MariaDB 10.11 and a Python forecasting environment,
  with HTTPS (Let's Encrypt, auto-renewing).
- **Data:** migrated from the laptop's XAMPP MariaDB (`vaxtracks10`) with every table's row count and
  every timestamp verified identical. The live server is now the source of truth; the laptop copy is stale.
- **Tests:** 90 PHP feature tests + 4 Python tests passing (1 Python-process test runs only when
  `FORECAST_TEST_PYTHON` is set).
- **Documents (claude.ai):** a feature report ("VaxTracks — System Feature Report") and a deployment
  guide ("VaxTracks — Azure Deployment Guide").

### Work completed, in order

1. **Feature report** of the whole system (modules, API, forecasting, data model, tests, gaps).
2. **Bug fixes:** Sanctum missing from `composer.json`/lock; `+639…` guardian numbers rejected by the SMS
   service; deleting/editing a recorded dose did not return stock; web login had no rate limit and
   accepted ambiguous display names.
3. **Azure deployment** (VM, MariaDB, Python venv, Nginx, HTTPS, cron, nightly backups) and full data
   migration.
4. **CHO admin password** set on the live server (by request); **PHP memory limit** raised to 512 MB to fix
   a 500 error on the CHO dashboard.
5. **`schedule:complete-cutoff` command** — ran once on production: confirmed 195 pending doses scheduled
   on or before 3 Dec 2026 as vaccinated (records + FEFO stock deduction) and marked their 7d/3d/1d
   reminders as sent, with zero SMS credits used.
6. **SMS Monitoring redesign** — "Manage Reminders" modal, BHW-friendly labels, automated daily reminders
   at 8:00 AM, live search that keeps focus, tidy two-row filter header.
7. **Database-backed SMS settings** — Live SMS API switch, manual-controls switch, daily SMS limit.
8. **CHO Administrative Dashboard redesign** — clickable KPI cards, NIP antigen coverage vs. 95% DOH
   target, 6-month demand outlook, critical shortage alerts, CSV export.
9. **UI clean-ups** — removed the top-bar Search (Ctrl K) palette, the dashboard Print / Health stations
   buttons and the Barangays column in the low-stock table; cache-busting for CSS/JS.

---

## 2. Files created or modified

### Created

| File | Purpose |
| --- | --- |
| `app/Console/Commands/CompleteCutoffSchedulesAndSms.php` | `schedule:complete-cutoff {--cutoff=2026-12-03} {--dry-run}`: marks 7d/3d/1d reminders SENT (no gateway call), then runs the "Confirm vaccinated" workflow for pending schedules up to the cutoff. Idempotent. |
| `app/Console/Commands/SendDueSmsReminders.php` | `sms:send-due`: daily automated reminders; sends each stage only on its own day (scheduled date − 7/3/1 days) for still-pending doses. |
| `app/Services/ImmunizationRecordingService.php` | The "Confirm vaccinated" domain logic (record + FEFO deduction), shared by the API and the cutoff command. |
| `app/Services/SmsSettings.php` | Reads/writes SMS settings from `system_settings`; enforces the daily SMS limit with a row lock. |
| `app/Services/ChoDashboardService.php` | All CHO dashboard figures (SQL-aggregated schedule statuses, antigen coverage, 6-month outlook, shortages). |
| `app/Services/InventoryThresholdService.php` | Forecast-based reorder levels and stock status, shared by Vaccine Inventory and the CHO dashboard. |
| `app/Http/Controllers/SystemSettingsController.php` | CHO-only endpoint to save SMS settings. |
| `app/Models/SystemSetting.php` | Key-value settings model. |
| `database/migrations/2026_12_01_090000_create_system_settings_table.php` | `system_settings` table (key, value, updated_by). |
| `public/js/settings-sms.js` | Confirmation dialog when turning the Live SMS API from OFF to ON. |
| `public/js/sms-live-search.js` | Background search on SMS Monitoring (750 ms debounce, focus kept, spinner). |
| `tests/Feature/CompleteCutoffSchedulesTest.php` | Cutoff command: confirms, deducts, marks SMS, idempotent, dry run, simulation. |
| `tests/Feature/SmsSettingsTest.php` | Settings defaults, CHO-only editing, manual-controls visibility and 403 guards, simulation, daily limit. |
| `tests/Feature/ChoDashboardTest.php` | Dashboard content/links, number formatting, CSV export permissions. |
| `PROJECT_SUMMARY.md` | This file. |

### Modified

| File | Change |
| --- | --- |
| `composer.json`, `composer.lock` | Added `laravel/sanctum` (was only in `vendor/`). |
| `config/database.php` | MySQL/MariaDB session timezone pinned to `+08:00` (`DB_TIMEZONE`), so stored timestamps read the same on any host. |
| `config/services.php` | `skysms.simulate` (`SMS_SIMULATE`) and `skysms.daily_reminder_time` (`SMS_DAILY_REMINDER_TIME`, default `08:00`). |
| `config/forecast.php` | Forecast cache extended from 6 hours to 8 days (rebuilt weekly). |
| `routes/web.php` | `cho.settings.sms.update`, `cho.dashboard.export`. |
| `routes/console.php` | `sms:send-due` daily at 08:00 Asia/Manila (in addition to the weekly `forecast:generate`). |
| `app/Services/SkySmsService.php` | Accepts `+639…`/`639…` numbers; simulation mode; daily-limit reservation before every gateway request. |
| `app/Services/VaccineInventoryService.php` | `reverseAdministration()` / `reassignAdministration()` (`ADMINISTRATION_REVERSAL` movements). |
| `app/Services/DemandForecastService.php` | Stockout detection treats reversals as restocks. |
| `app/Http/Controllers/Auth/LoginController.php` | 5-attempt/60 s rate limit; display-name login only when unique. |
| `app/Http/Controllers/OperationsWorkflowController.php` | Stock reversal on dose delete/edit; SMS page data; 403 guard on manual SMS actions; uses `InventoryThresholdService`. |
| `app/Http/Controllers/Api/V1/ImmunizationController.php` | Uses `ImmunizationRecordingService`; stock reassignment on edit. |
| `app/Http/Controllers/DashboardController.php` | CHO dashboard via `ChoDashboardService`; CSV export action. |
| `app/Http/Controllers/AccountSettingsController.php` | Passes SMS settings to the Settings page. |
| `app/Providers/AppServiceProvider.php` | `@versionedAsset` Blade directive (cache-busting); `SmsSettings` registered per request. |
| `resources/views/operations/sms.blade.php` | SMS Monitoring redesign, modal, live search, manual-controls toggling, status badge. |
| `resources/views/cho/dashboard.blade.php` | CHO dashboard redesign. |
| `resources/views/settings/edit.blade.php` | SMS Reminder Settings section (CHO switches; BHW read-only). |
| `resources/views/components/vt-kpi-card.blade.php` | Subtitle and "View →" cue. |
| `resources/views/components/vt-topbar.blade.php`, `resources/views/layouts/app.blade.php` | Removed Search (Ctrl K) palette; versioned asset URLs. |
| Other views loading CSS/JS (`auth/*`, `operations/inventory`, `patients/*`) | Switched to `@versionedAsset`. |
| `public/js/operations-sms.js` | Modal logic; delegated listeners so refreshed rows keep working. |
| `public/js/auto-submit-filters.js` | Skips forms marked `data-live-search`. |
| `public/css/operations.css`, `public/css/vt-ui.css` | Styles for the SMS page, modal, switches, CHO dashboard, print. |
| `.env.example` | `DB_TIMEZONE`, `SMS_SIMULATE`. |
| `phpunit.xml` | `SMS_SIMULATE=false` for tests. |
| `tests/Feature/*` (SkySms, Operational workflow, Authentication, SMS monitoring) | New and updated tests for the fixes above. |

`vaxtracks-erd.png` (an ERD image that appeared in the project folder) was also committed, with `9c3d87d`.

### Outside the repository

- **Laptop:** `Downloads\november 19 26\vaxtracks-deploy\` holds the database exports (personal data, keep
  private), `recreate-cache-table.sql`, `row-counts-at-export.txt`, and the pre-cutoff backup
  `prod-before-cutoff-2026-12-01.sql.gz`. SSH key: `%USERPROFILE%\.ssh\vaxtracks_azure` (no passphrase).
- **Server:** app in `/var/www/vaxtracks`; nightly backups in `/var/backups/vaxtracks` (14 days) and
  `~/latest-backup.sql.gz`; backup script `/usr/local/bin/vaxtracks-backup.sh`; DB password in
  `~/.vaxtracks-db-password`.
- **Google Calendar:** reminder on 22 Dec 2026 about the Azure credit expiring on 29 Dec.

---

## 3. Key technical decisions, rules and constraints

### Data and time

- **The live MariaDB is the source of truth.** Never run `migrate:fresh`, `migrate:reset`, `db:wipe` or
  `db:seed` on the server. `migrate --force` only applies new migrations.
- **UTC+8 everywhere for the database.** The server OS is `Asia/Manila`, MariaDB `default-time-zone =
  '+08:00'`, and the app pins the DB session to `+08:00`. Changing any of these shifts stored times by 8 h.
- The Laravel app timezone stays `UTC` (unchanged from the original), so `forecast:generate` runs Monday
  02:00 UTC = 10:00 PH; `sms:send-due` is explicitly scheduled in `Asia/Manila`.
- XAMPP's `cache` table was damaged (error 1932) and was recreated empty on the server; the app uses
  `CACHE_STORE=file`.

### Stock

- Dose deductions use **FEFO** (earliest expiry first) and are logged in `vaccine_inventory_movements`.
- Deleting a dose, or editing it to another vaccine/station, writes an `ADMINISTRATION_REVERSAL` and
  returns the unit to its original batch; a record is never reversed twice.
- **Low stock** everywhere means the forecast-based reorder level (`InventoryThresholdService`), not the
  stored `reorder_level` column, so the dashboard and inventory page always agree.

### SMS

- **Three layers protect credits:** `system_settings.sms_api_enabled` (Live SMS API switch, falls back to
  `.env SMS_SIMULATE` only while unset), `daily_sms_limit` (default 200, counted per Philippine date with a
  row lock), and simulation mode (marks SENT without calling SkySMS).
- **Current production state:** Live SMS API **OFF** (simulation), manual SMS controls **OFF**,
  daily limit 200. Keep the API off while guardian numbers are dummy data (they may belong to real people).
- Automated reminders send each stage only on its own day; missed stages are left for BHWs, so guardians
  never get catch-up bursts.
- SMS Monitoring is always visible to BHWs as a delivery log; `manual_sms_testing_enabled` only shows/hides
  the checkboxes, bulk bar, Action column and modal, and the manual endpoints return 403 while it is off.

### Front end

- Plain Blade + CSS + vanilla JS (no Tailwind classes in views, no build step); Tailwind sizes in specs
  are translated to CSS. Charts on the CHO dashboard are HTML/CSS, not Chart.js.
- Every CSS/JS include uses `@versionedAsset(...)` so browsers fetch new files after a deploy.
- Live-updated regions use event delegation (`document.addEventListener`) so swapped-in rows keep working.

### Deployment and operations

- **Deploy procedure** (on the server, after `git push`): backup → `artisan down` → `git pull` →
  `chown azureuser bootstrap/cache` → `composer install --no-dev` → `chown www-data storage bootstrap/cache`
  → `migrate --force` → `optimize` → reload php-fpm → `artisan up`. Run `artisan` as `www-data`.
- PHP-FPM `memory_limit = 512M`, `max_execution_time = 180`, upload limit 12 MB.
- Python forecasting uses `/var/www/vaxtracks/.venv` via `PYTHON_BINARY`; without it the PHP moving-average
  fallback is used.
- SSH (port 22) is restricted to one IP address in the Azure network security group; update the rule
  (*VM → Networking → port 22 → Source: My IP address*) whenever the admin's internet IP changes.
- **Azure free-trial credit expires 29 Dec 2026**: upgrade to pay-as-you-go or download a final backup
  before then. Microsoft does not publish when a lapsed trial's data is deleted.

### Known open items

- Item 8 of the report: imported historical indicators (CSV import) are stored but not used by forecasts.
- Composer reported 15 security advisories across 7 packages (`composer audit`), not yet addressed.
- 77 of 105 station-vaccine pairs are projected to run short within 3 months (CHO dashboard).
- The CHO admin password set on 29 Nov is weak and should be changed in Settings.
