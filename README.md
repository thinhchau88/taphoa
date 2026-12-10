# Tạp Hóa — Grocery E-commerce & POS

A grocery store system with a customer website, a back office and a point of sale, built as a Laravel modular monolith on MySQL. The interface is Vietnamese and prices are in VND.

**Status:** Phase 3 of 12 — project foundation. The application runs, the module structure, shared kernel, foundation tables, base layouts and shared components exist. No authentication or business features yet. See [docs/PROJECT_PROGRESS.md](docs/PROJECT_PROGRESS.md).

## Requirements

| Tool | Version |
|---|---|
| PHP | 8.2 or newer, with `bcmath`, `intl`, `mbstring`, `pdo_mysql`, `openssl`, `fileinfo`, `gd` |
| Composer | 2.x (2.7 or newer recommended) |
| MySQL | 8.0 or newer (see the note on MariaDB in the installation guide) |
| Node.js | 20 or newer, with npm |

## Quick start

```bash
composer install
cp .env.example .env            # then set DB_USERNAME / DB_PASSWORD
php artisan key:generate
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

Open <http://localhost:8000>. Full instructions, including the test database and Windows/XAMPP notes: [docs/installation.md](docs/installation.md).

## Useful URLs

| URL | What |
|---|---|
| `/` | Storefront layout (placeholder page) |
| `/ui-kit/storefront` | Storefront design system and components (local only) |
| `/ui-kit/admin` | Back-office layout and components (local only) |
| `/health` | Application and database status (JSON) |
| `/up` | Framework liveness check |

## Daily commands

```bash
composer dev            # web server + queue worker + Vite, together
composer test           # automated tests (uses the taphoa_test database)
composer format         # fix code style (Laravel Pint)
composer analyse        # static analysis (Larastan)
composer check          # style check + static analysis + tests
npm run build           # production asset build
```

## How the code is organised

```
app/
  Modules/<Name>/     21 business modules (Customer, Product, Pricing, Inventory, Order, ...)
  Shared/             Shared kernel: Money, BusinessTime, TextFolder, sequences, audit, errors
config/
  modules.php         Which modules are enabled and how their routes are mounted
  navigation.php      Admin and storefront menus
  shop.php            Display time zone, currency and formats
database/migrations/  All migrations, in dependency order
resources/
  views/components/   Layouts and shared Blade components (storefront/, admin/)
  css, js/            storefront/, admin/, shared/
tests/                Unit, Feature, Architecture
docs/                 Requirements, database design, architecture, lifecycles
```

A module needs no boilerplate: add `Routes/admin.php` or `Providers/<Name>ServiceProvider.php` inside it and it is picked up automatically. Modules talk to each other only through `Contracts`, `DTOs`, `Enums` and `Events`; an architecture test enforces this.

## Conventions worth knowing

- **Time:** everything is stored in UTC. `BusinessTime` converts for display (Asia/Ho_Chi_Minh) and decides which business day a moment belongs to. In Blade use `@datetime($value)` and `@date($value)`.
- **Money:** use `App\Shared\Money\Money` (integer đồng, no floats). In Blade use `@money($value)`.
- **Quantities:** whole numbers, always in a specific packaging unit.
- **Errors:** throw a `BusinessException` for a rule the user broke; it becomes a flash message or a JSON envelope automatically.
- **AJAX:** every endpoint answers `{ success, message, data, errors }`.

## Documentation

Start with [docs/PROJECT_PROGRESS.md](docs/PROJECT_PROGRESS.md). Key documents: [requirements](docs/requirements.md), [business rules](docs/business-rules.md), [database design](docs/database-design.md), [data dictionary](docs/data-dictionary.md), [architecture](docs/architecture.md), [installation](docs/installation.md), [changelog](docs/CHANGELOG.md).

## Secrets

`.env` is ignored by git and must never be committed. `.env.example` contains no credentials.
