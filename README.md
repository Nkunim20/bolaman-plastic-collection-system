# Bolaman Plastic Collection Management System (PCMS)

A complete, responsive, database-driven PHP & MySQL/MariaDB web application for **Bolaman**, a recyclable plastic collection company in Ghana.

The platform coordinates **recyclable plastic separation, household collection requests, collector management, aggregation-point classification and verified weighing, historical plastic purchase pricing, collector payment calculations and disbursement, inventory batching, recycling-plant transfers, audit trails, and management reporting**.

> **Scope Note:** This platform manages **recyclable plastics only** (PET, HDPE, LDPE, PP, etc.) and does not manage general household rubbish collection or household waste collection fees.

---

## Technology Stack

- **Frontend:** Responsive HTML5, CSS3 (Bolaman environmental green theme), Vanilla ES6+ JavaScript
- **Backend:** PHP 8.2+ (modular layered MVC architecture, native PDO prepared statements, server-side RBAC, CSRF & idempotency protection)
- **Database:** MySQL 8.0 / MariaDB 10.6+ (32 normalized InnoDB tables with foreign keys, check constraints, indexes, and ACID transactions)

---

## Project Structure

```text
bolaman-plastic-system/
├── config/
│   ├── app.php                 # App metadata, Africa/Accra timezone, GHS default currency
│   ├── database.php            # PDO configuration & optional .env loader
│   └── permissions.php         # Canonical 7 roles & Section 4 account creation matrix
├── database/
│   ├── schema.sql              # Complete 32-table relational DDL
│   ├── seed.sql                # Realistic Ghanaian sample data & test accounts
│   ├── install.php             # One-command CLI database creator & seeder
│   └── backups/                # Admin-generated SQL backup dumps
├── public/
│   ├── index.php               # Front controller & HTTP router
│   └── assets/
│       ├── css/app.css         # Responsive green-led design system
│       └── js/app.js           # Dynamic weighing rows, payment totals, confirmation modals
├── src/
│   ├── Core/                   # Database, Auth, RBAC, Csrf, Idempotency, Validator, Router
│   ├── Services/               # Transactional domain services (Account, Collection, Pricing, Delivery, Payment, Inventory/Transfer, Incentive, Dispute/Correction, Report, Audit, Notification, Backup)
│   ├── Controllers/            # Role & module HTTP controllers
│   └── Views/                  # Layouts, 7 role dashboards, and all operational views
└── tests/
    └── workflow_and_security_test.php  # Automated test suite covering all 22 scenarios
```

---

## Setup & Installation Instructions

### 1. Prerequisites
- **PHP 8.1+** with extensions: `pdo_mysql`, `mbstring`, `openssl`, `json`
- **MySQL 8.0+** or **MariaDB 10.6+** (e.g., via XAMPP, AMPPS, WAMP, or standalone MySQL Server)

### 2. Configure Database Credentials
Copy `.env.example` to `.env` in the project root and update your MySQL credentials if needed:

```bash
copy .env.example .env
```

Default `.env` values:
```ini
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=bolaman_plastic_db
DB_USER=root
DB_PASS=
```

### 3. Initialize Database & Seed Sample Data
Run the automated installer from the project root:

```bash
php database/install.php --seed
```

*(Alternatively, import `database/schema.sql` followed by `database/seed.sql` into phpMyAdmin or MySQL CLI.)*

### 4. Start the Application

#### Option A — XAMPP Apache (Recommended)
1. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
2. Open your browser to: **http://localhost/bolaman**

#### Option B — PHP Built-in Server
Launch PHP's built-in development server pointing at `public/`:

```bash
cd C:\xampp\htdocs\bolaman
php -S 127.0.0.1:8080 -t public public\index.php
```

Open your browser to: **http://127.0.0.1:8080**

---

## Development Test Accounts

All seeded demo accounts use the password: **`Bolaman@2026`**

| Role | Email | Username | Scope / Notes |
|---|---|---|---|
| **Household** | `household@bolaman.com` | `household1` | Akosua Frimpong (East Legon, Accra) |
| **Household #2** | `household2@bolaman.com` | `household2` | Daniel Asante (Spintex, Accra) |
| **Collector** | `collector@bolaman.com` | `collector1` | Kojo Tetteh (Default hub: Madina Hub) |
| **Collector #2** | `collector2@bolaman.com` | `collector2` | Esi Nyarko (Default hub: Spintex Center) |
| **Aggregator** | `aggregator@bolaman.com` | `aggregator1` | Ama Serwaa (Assigned: Madina & Spintex hubs) |
| **Aggregator #2** | `aggregator2@bolaman.com` | `aggregator2` | Yaw Adjei (Assigned: Tema Depot) |
| **Recycling Plant** | `plant@bolaman.com` | `plant_tema` | Tema EcoRecycle Polymers Ltd. |
| **Finance Staff** | `finance@bolaman.com` | `finance1` | Kofi Boateng |
| **Head of Operations** | `ops@bolaman.com` | `head_ops` | Abena Osei |
| **System Administrator** | `admin@bolaman.com` | `admin` | Kwame Mensah |

---

## Running the Automated Test Suite

The test suite executes all **22 end-to-end business workflow, security, RBAC, and anti-duplication scenarios** directly against MySQL:

```bash
php tests/workflow_and_security_test.php
```

---

## Configurable Policies (Admin → System Configuration)

Policies not yet finalized by Bolaman remain configurable in `system_settings` rather than hardcoded:
- Accepted recyclable plastic categories (`plastic_categories`)
- Incentive programmes & calculation rules (`incentive_programmes` — inactive by default; no imaginary rewards generated)
- Collector engagement model (`collector_employment_mode`), payer entity (`collector_payer_entity`), and payment methods (`payment_methods`)
- Rate lookup date basis (`delivery_date` vs `collection_date`), rate approval policy (`single_step_ops` vs `two_step_approval`), and household rate visibility
- Alternative aggregation point authorization, team collection toggle, collector acceptance requirement, and weighing/dispute SOP notes
