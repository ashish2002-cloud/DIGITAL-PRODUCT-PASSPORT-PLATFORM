# Digital Product Passport (DPP) Platform

A modular PHP 8+ and MySQL/MariaDB web application and REST API built from the IEEE 830 Software Requirements Specification (SRS v1.0) and System Architecture specification.

## Architecture Overview

- **Single Primary Backend:** Server-rendered PHP 8.2+ application with modular separation across Presentation (`*.php`), Application Services (`modules/*/Service.php`), Data-Access Repositories (`modules/*/Repository.php`), and Relational Database (`sql/schema.sql`).
- **Database:** MySQL / MariaDB (`InnoDB`, `utf8mb4`) with foreign-key constraints, `UNIQUE` constraint on `products.product_id`, normalized tables (`users`, `user_roles`, `batches`, `products`, `materials`, `product_documents`, `lifecycle_events`, `ownership_transfers`, `repairs`, `recycling_records`, `qr_scans`), and database transactions for multi-step operations.
- **Security & Integrity:**
  - Server-side Role-Based Access Control (`ADMIN`, `MANUFACTURER`, `CONSUMER`, `REPAIRER`, `RESELLER`, `RECYCLER`) with multi-role support (`user_roles`).
  - `password_hash()` / `password_verify()`, CSRF tokens on all state-changing forms, and PDO prepared statements on all queries.
  - Append-oriented lifecycle events with a **tamper-evident** SHA-256 hash chain (`previous_hash` + `event_hash`).
  - Privacy-filtered passports: owner identities and internal manufacturer notes are hidden from unauthorized/public viewers.
  - Configurable QR scan anomaly detection (`SCAN_ANOMALY_THRESHOLD` within `SCAN_ANOMALY_WINDOW_MINUTES`).
- **Offline QR Code Generation:** Pure-PHP ISO/IEC 18004 QR Code SVG generator (`modules/passport/QrCodeGenerator.php`) encoding the canonical passport URL.

## Project Structure

```text
├── api/                  # REST API front controller and endpoint dispatcher
├── assets/
│   ├── css/style.css     # Responsive desktop & mobile stylesheet
│   └── js/app.js         # Camera QR scanner & dynamic form helpers
├── config/
│   ├── config.php        # Environment & .env loader
│   └── db.php            # PDO MySQL / SQLite connection & transaction helper
├── docs/
│   └── API.md            # REST API reference
├── includes/
│   ├── auth.php          # Session, CSRF, API token & server-side RBAC
│   ├── functions.php     # Validation, escaping, ID generation & upload helpers
│   └── layout.php        # Shared HTML header, role-aware nav & footer
├── modules/
│   ├── lifecycle/        # Append-only events & SHA-256 tamper-evident chain
│   ├── materials/        # Material composition validation & storage
│   ├── ownership/        # Ownership transfer workflow & history
│   ├── passport/         # Passport visibility filtering, QR SVG & scan logging
│   ├── products/         # Product & batch registration and editing
│   ├── recycling/        # Resale & end-of-life recycling/recovery records
│   ├── repairs/          # Repair/service records & condition updates
│   ├── users/            # Registration, authentication & admin role management
│   └── verification/     # Authenticity verification & scan anomaly alerts
├── sql/
│   ├── schema.sql        # MySQL / MariaDB DDL schema
│   ├── schema_sqlite.sql # Portable SQLite schema for zero-daemon local/test mode
│   ├── seed.sql.php      # Programmatic seeder (all 6 roles + sample passports)
│   └── seed.php          # CLI seeder entrypoint
├── storage/uploads/      # Uploaded certificates and product images
├── tests/
│   └── run_tests.php     # Automated unit, RBAC, hash-chain & API test suite
├── .env.example
├── .htaccess
├── router.php            # Built-in PHP server router
└── *.php                 # Presentation pages (index, login, register, dashboard, etc.)
```

## Quick Start

### Option A: XAMPP (Apache + MySQL/MariaDB)
1. Copy `.env.example` to `.env` and configure `DB_HOST`, `DB_NAME=dpp_platform`, `DB_USER`, `DB_PASS`, and `APP_URL`.
2. Import `sql/schema.sql` into MySQL/MariaDB (`mysql -u root < sql/schema.sql`).
3. Seed demo data for all 6 roles:
   ```bash
   php sql/seed.php
   ```
4. Serve the project under Apache (`htdocs`) or run with PHP's built-in server:
   ```bash
   php -S localhost:8000 router.php
   ```

### Option B: Zero-Daemon Local Preview (SQLite)
1. Copy `.env.example` to `.env` and set `DB_DRIVER=sqlite`.
2. Run:
   ```bash
   php -S localhost:8000 router.php
   ```
   The SQLite database and demo records initialize automatically on first request.

## Demo Accounts (Seeded)

| Role | Username | Password | API Token |
| :--- | :--- | :--- | :--- |
| ADMIN | `admin` | `Admin@1234` | `dpp_demo_admin_token` |
| MANUFACTURER | `manufacturer` | `Mfg@1234` | `dpp_demo_mfg_token` |
| CONSUMER | `consumer` | `Consumer@1234` | `dpp_demo_consumer_token` |
| REPAIRER | `repairer` | `Repair@1234` | `dpp_demo_repairer_token` |
| RESELLER | `reseller` | `Resell@1234` | `dpp_demo_reseller_token` |
| RECYCLER | `recycler` | `Recycle@1234` | `dpp_demo_recycler_token` |

## Running Automated Tests

```bash
php tests/run_tests.php
```
