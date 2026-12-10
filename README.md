<div align="center">

# 💉 VaxTrack

### Every child. Every dose. On time.

**Web-based immunization tracking and vaccine inventory for the City Health Office and barangay health stations of Tacloban City.**

![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL%20%2F%20MariaDB-4479A1?logo=mysql&logoColor=white)
![Python](https://img.shields.io/badge/Python-3.10+-3776AB?logo=python&logoColor=white)
![Sanctum](https://img.shields.io/badge/API-Laravel%20Sanctum-FF2D20)
![SMS](https://img.shields.io/badge/SMS-SkySMS-2EA44F)

[Features](#-features) · [Architecture](#-architecture) · [Quick start](#-quick-start) · [Configuration](#-configuration) · [Scheduled tasks](#-scheduled-tasks) · [API](#-api) · [Deployment](#-deployment)

</div>

---

## ✨ Overview

VaxTrack follows each child's **Expanded Program on Immunization (EPI)** schedule, reminds guardians by SMS, tracks vaccine stock with **first-expiry-first-out (FEFO)** deduction, and forecasts vaccine demand per health station.

| | |
| --- | --- |
| 📅 **Automatic EPI schedules** | Every registered child gets a full schedule. Doses move through *Pending → Due → Overdue → Completed*. |
| 📲 **SMS reminders** | Guardians are reminded before, on, and after a dose's due date. |
| 📦 **FEFO inventory** | Per-station stock with a full ledger of every movement. |
| 📈 **Demand forecasting** | Weekly Python forecasts drive reorder levels and low-stock alerts. |

> 📐 See the [system flowchart](SYSTEMFLOWCHART.MD) for the architecture, data flow, and user workflows.

![Entity relationship diagram](vaxtracks-erd.png)

---

## 🚀 Features

### 👥 Roles

| Role | Scope |
| --- | --- |
| **CHO Administrator** | City-wide. Manages health stations, BHW accounts, the vaccine catalogue, inventory, demand forecasts and system settings. |
| **Barangay Health Worker (BHW)** | Limited to their assigned health station. Registers children, records doses and follows up on reminders. |

### 🧒 Children and immunizations

- Register a child together with their guardian, either a new guardian or one already on record.
- Edit a child's profile and the guardian's details, including the contact number.
- An EPI schedule is generated automatically for every child.
- Record doses as they are given, and add historical doses for children vaccinated before they were registered.
- Each child has an immunization history on their profile.

### 📦 Vaccine inventory

- Stock is held per health station, and doses are deducted **first-expiry-first-out (FEFO)**.
- Every stock movement is written to a ledger: receipts, adjustments, administrations and reversals.
- Low stock is flagged using reorder levels derived from the demand forecast. The same rule is used on every dashboard.

### 📈 Demand forecasting

- A Python engine (pandas, statsmodels, scikit-learn) forecasts each station's monthly vaccine demand.
- Forecasts regenerate weekly. CHO administrators can also regenerate or export them on demand.

### 📲 SMS reminders

- Guardians get reminders through the **SkySMS** gateway at each stage of a dose: before it is due, on the due date and when it is overdue.
- Reminders are sent automatically every day at **08:00 (Asia/Manila)**. A daily sending limit is enforced.
- The **SMS Monitoring** page shows the reminder queue with live search and filters. Optional manual controls let staff send, resend and bulk-update reminders.
- A **simulation mode** marks reminders as sent without calling the gateway, which is useful for demos and testing.
- CHO administrators can change SMS settings from **Settings** without redeploying.

### 📊 Dashboards

| Dashboard | What it shows |
| --- | --- |
| **CHO** | City-wide KPIs, stock status per health station, low-stock stations, and an export. |
| **BHW** | The station's KPIs, upcoming vaccinations, follow-up counts, the station's stock status, quick actions and recent records. |

---

## 🧱 Architecture

```mermaid
flowchart LR
    BHW["Barangay Health Worker"] --> APP
    CHO["CHO Administrator"] --> APP
    CLIENT["API client"] -->|"Sanctum token"| APP

    subgraph APP["VaxTrack (Laravel 12)"]
        direction TB
        EPI["EPI scheduling"]
        INV["FEFO inventory"]
        REM["SMS reminders"]
        FC["Forecasting service"]
    end

    APP --> DB[("MySQL / MariaDB")]
    FC --> PY["Python engine<br/>pandas · statsmodels · scikit-learn"]
    REM --> SMS["SkySMS gateway"]
    SMS --> G["Guardians"]
```

### 🛠 Tech stack

| Layer | Technology |
| --- | --- |
| **Backend** | Laravel 12 (PHP 8.2+), Laravel Sanctum |
| **Database** | MySQL / MariaDB; SQLite for tests |
| **Frontend** | Blade templates, plain CSS, vanilla JavaScript, Lucide icons |
| **Forecasting** | Python 3 with pandas, numpy, statsmodels and scikit-learn (`scripts/forecast_vaccines.py`) |
| **SMS** | SkySMS HTTP API |

---

## ⚡ Quick start

### Requirements

- PHP 8.2 or newer, with the extensions Laravel needs
- Composer
- MySQL or MariaDB (XAMPP works)
- Python 3.10 or newer
- Node.js *(optional; only needed for Vite assets)*

### 1. Clone and install

```bash
git clone https://github.com/ashvin21005/vaxtracks10.git
cd vaxtracks10
composer install
cp .env.example .env
php artisan key:generate
```

### 2. Configure the database

Edit `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=vaxtracks
DB_USERNAME=root
DB_PASSWORD=
DB_TIMEZONE=+08:00
```

### 3. Set up the forecasting environment

```bash
python -m venv .venv

# Windows
.venv\Scripts\pip install -r requirements.txt

# Linux / macOS
.venv/bin/pip install -r requirements.txt
```

Set `PYTHON_BINARY` in `.env` if the interpreter is somewhere other than the default (`.venv\Scripts\python.exe` on Windows, `python3` elsewhere).

### 4. Create tables and seed reference data

This seeds barangays, Tacloban health stations, vaccines and the CHO administrator account.

```bash
# The CHO admin password must be at least 12 characters long
CHO_ADMIN_PASSWORD="choose-a-strong-password" php artisan migrate --seed
```

> 🔐 The administrator signs in as `cho.admin` and **must change the password at first login**. Override the username, name and email with `CHO_ADMIN_USERNAME`, `CHO_ADMIN_NAME` and `CHO_ADMIN_EMAIL`.

<details>
<summary><b>Optional: load three years of sample data</b></summary>

Useful for demos and forecasting.

```bash
php artisan db:seed --class=ThreeYearHistoricalDatasetSeeder
```

</details>

### 5. Run it

```bash
php artisan serve
```

---

## ⚙️ Configuration

| Variable | Purpose |
| --- | --- |
| `SKYSMS_BASE_URL` | SkySMS API base URL |
| `SKYSMS_API_KEY` | SkySMS API key. Keep it secret and never commit it. |
| `SMS_SIMULATE` | When `true`, reminders are marked sent without calling SkySMS (no credits used) |
| `PYTHON_BINARY` | Python interpreter for the forecasting engine |
| `DB_TIMEZONE` | Database session timezone. Keep it at `+08:00`. |

The daily limit, the live-API switch and the manual controls are SMS settings stored in the database. CHO administrators change them under **Settings**.

---

## ⏰ Scheduled tasks

Add Laravel's scheduler to cron on the server:

```cron
* * * * * cd /path/to/vaxtracks && php artisan schedule:run >> /dev/null 2>&1
```

| Command | When | What it does |
| --- | --- | --- |
| `forecast:generate` | Mondays at 02:00 | Regenerates vaccine demand forecasts |
| `sms:send-due` | Daily at 08:00 (Asia/Manila) | Sends the reminders due that day. `--date=YYYY-MM-DD` runs it as of another date. |
| `schedule:complete-cutoff` | Manual | Marks schedules and SMS stages before a cutoff date as completed (one-time data cleanup) |

---

## 🔌 API

REST endpoints under `/api/v1` for **patients**, **guardians** and **immunizations**, secured with Laravel Sanctum token authentication.

Request a token with:

```http
POST /api/v1/tokens
```

---

## 🧪 Testing

```bash
php artisan test
```

Tests run against an in-memory SQLite database with SMS simulation turned off.

---

## 🌐 Deployment

The production instance runs on an Ubuntu VM with Nginx, PHP-FPM 8.3, MariaDB and Let's Encrypt HTTPS.

To update it:

```bash
# take a database backup first
git pull origin MODEL_DEVELOPMENT
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize
sudo systemctl reload php8.3-fpm
```

---

## 🗂 Project structure

```
app/
├── Console/Commands/     forecast, SMS and cutoff commands
├── Http/Controllers/     web controllers and the Api/V1 controllers
├── Models/               Child, Guardian, Vaccine, VaccineInventory, SmsNotification, ...
└── Services/             EPI scheduling, FEFO inventory, forecasting, SMS, dashboards
database/
├── migrations/           schema
└── seeders/              reference data and the 3-year sample dataset
public/css, public/js     styles and page scripts
resources/views/          Blade templates
scripts/                  Python forecasting engine
tests/                    feature and unit tests
```

---

<div align="center">

Built for the **City Health Office of Tacloban City** 🇵🇭

</div>
