# CargoTrace — Shipment Tracking & Delay Management

A Laravel 12 web application and REST API for tracking international cargo, detecting delays and managing logistics exceptions.
Built for Web Programming 2 (Final Project). **Group scenario: Group A — Southeast Asia → Europe, delay threshold 12 h, main exception `CUSTOMS_HOLD`, KPI = on-time delivery rate** (all configurable in `.env`).

## Problem
Customers and operators lose time chasing the status of cargo that crosses several ports. CargoTrace keeps one trustworthy timeline per shipment, calculates delay automatically from the promised arrival time, records exceptions (customs holds, weather…) and shows everything on a map and dashboard.

## Features
* Three roles: **Administrator**, **Logistics Operator**, **Customer** (server-side authorisation with Policies, Gates and `role` middleware).
* Shipment lifecycle `CREATED → BOOKED → PICKED_UP → IN_TRANSIT → DELIVERED` (+ `CANCELLED`), validated in the backend; terminal states are final.
* Append-only tracking events, timeline and current location.
* ETA / delay engine (LOW / MEDIUM / HIGH) with a visible explanation.
* Exceptions with type, severity, status flow, detection and resolution time.
* Leaflet + OpenStreetMap map (route, events, current position, attribution).
* External APIs: **Nominatim** geocoding and **Open-Meteo** weather via Laravel HTTP client (timeout, error and empty-result handling, no key in code).
* Dashboard (totals, in transit, delivered, delayed, open exceptions, by status/carrier, delay & exception rate, 3 KPIs) with Chart.js, loaded by Fetch API.
* Cargo value and shipping cost in **49 world currencies** (ISO 4217, list in `config/currencies.php`), each with its own currency.
* Search, filter, sort and server-side pagination.
* In-app notifications (optional e-mail), audit log (who/what/when/before/after).
* REST API with Sanctum, JSON error format, Postman collection.
* Service layer: `ShipmentService`, `TrackingService`, `EtaService`, `ExceptionService`.
* 60+ automated tests (feature + unit).

## Language
The documentation is in English; the user interface is in Indonesian (status codes such as `IN_TRANSIT` and the REST API stay in English).

## Architecture
See `docs/architecture.png` and `docs/erd.png` (sources `.mmd`). Data dictionary: `docs/DATA_DICTIONARY.md`. API: `docs/API.md`.

![Architecture](docs/architecture.png)
![ERD](docs/erd.png)

## Requirements
PHP ≥ 8.2, Composer, MySQL 8 / MariaDB, (Node is **not** required: Tailwind, Leaflet and Chart.js load from CDNs).

## Installation (Windows / XAMPP)
```bash
composer create-project laravel/laravel cargotrace
cd cargotrace
php artisan install:api          # installs Sanctum (answer "no" if asked about extra migrations)
# copy the CargoTrace files over the fresh project (overwrite when asked), then:
copy .env.example .env
php artisan key:generate
# create an empty MySQL database called "cargotrace" (phpMyAdmin), then:
php artisan migrate:fresh --seed
php artisan serve
```
Open http://127.0.0.1:8000

### Demo accounts (seed data)
| Role | Email | Password |
|---|---|---|
| Administrator | admin@cargotrace.com | admin12345 |
| Operator | operator@cargotrace.com | operator12345 |
| Customer | customer@cargotrace.com | customer12345 |

Seed data contains fictional carriers and ~16 shipments in every state (on-time, late, delayed in transit, exceptions open/investigating/resolved).

## Configuration (group scenario)
Edit `.env`, then `php artisan config:clear`:
```
CARGO_DELAY_LOW_MAX_HOURS=6        # 0–6 h late = LOW
CARGO_DELAY_HIGH_THRESHOLD_HOURS=12  # >6–12 h = MEDIUM, above = HIGH
CARGO_GROUP_KPI=on_time_delivery_rate
CARGO_GROUP_MAIN_EXCEPTION=CUSTOMS_HOLD
```
`GEOCODING_USER_AGENT` must contain your contact e-mail (Nominatim policy). No API key is required.

## Business rules
* Status can only move forward along the lifecycle; `DELIVERED`/`CANCELLED` are final. Only `TrackingService` changes status.
* Tracking events cannot be edited/deleted, cannot be dated in the future or earlier than the latest event.
* Delay = (delivered time, else current ETA, else now when overdue) − expected arrival. Same rule in PHP (`EtaService`) and SQL (`Shipment::scopeDelayed`).
* Customers see only their own shipments; operators change only shipments assigned to them; role can never be set through registration or mass assignment.
* Exceptions follow `OPEN → INVESTIGATING → RESOLVED`; resolving requires notes.

## Tests
```bash
php artisan test
```
Tests use an in-memory SQLite database (see `phpunit.xml`), external APIs are faked with `Http::fake()`. Last run: **148 passed (636 assertions)**. See `docs/TEST_EVIDENCE.md`.

## Security
Bcrypt password hashing, CSRF on all forms, Blade escaping (map popups built with DOM text), Eloquent bindings (no raw SQL with user input), FormRequest validation, `$fillable` mass-assignment protection, rate-limited login, Sanctum tokens, no secrets in the repository (`.env` is git-ignored; `.env.example` has placeholders only).

## Deployment
Any host with PHP 8.2+ and MySQL works (Railway, Render, shared hosting, VPS). Set the environment variables from `.env.example` (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, DB_*), then run `php artisan migrate --force --seed`, `php artisan config:cache`, and point the web root to `public/`. Live URL: https://cargotrace-production-784b9918.up.railway.app.

## Known limitations
* Nominatim is rate limited (1 request/s) — results are cached and used only on demand.
* Weather is informational and does not change ETA.
* E-mail notifications are optional and untested against a real SMTP server.
* No real-time push; the dashboard refreshes every 30 s.
* Single time zone for display (`APP_TIMEZONE`).

## Future work
Real-time updates (WebSockets), carrier API integration, document upload (bill of lading).

## Attribution
See `docs/ATTRIBUTION.md`.
