# System Architecture

Architecture of the Laravel application. The foundation (module registration, shared kernel, layouts, quality tooling) was implemented in Phase 3; see [installation.md](installation.md) for the practical conventions. Business modules are still to be built. Module-by-module detail is in [module-responsibilities.md](module-responsibilities.md); diagrams are in [architecture-diagrams/](architecture-diagrams/).

## 1. Overview

- **One deployable application**: Laravel 12 on PHP 8.2, MySQL 8, server-rendered Blade with jQuery/AJAX. No SPA framework.
- **Modular monolith**: 21 business modules plus a shared kernel, in one codebase and one database. Modules own their tables and expose a small public interface; everything else is private to the module.
- **Three user interfaces** on the same core: storefront (customers), admin, POS. Each has its own route group, layout and assets; none contains business logic.
- **One write path for sales**: website checkout, POS checkout and staff-entered orders all go through the Sales engine.

## 2. Technology decisions

| Topic | Decision | Reason |
|---|---|---|
| Framework | Laravel 12 | Installed PHP is 8.2.12; Laravel 13 needs 8.3. |
| Database | MySQL 8, InnoDB | Confirmed. Uses check constraints, generated columns, `FOR UPDATE`. |
| Sessions, cache, queue | Database drivers | No extra infrastructure on a single-store server. All three can be switched to Redis by configuration if load requires. |
| Assets | Vite; three entry bundles (storefront, admin, pos) | Standard Laravel tooling; jQuery loaded per bundle. |
| Admin/POS UI kit | Tabler (Bootstrap 5, MIT) — proposed in Phase 1, to be confirmed before the UI phase | Blade-friendly, jQuery-compatible. |
| RBAC | Own implementation on `roles`/`permissions` tables with Laravel Gates and Policies | Only admins have roles, with no per-user overrides; five small tables and one gate hook cover it without a package. |
| Module mechanism | Plain PSR-4 namespaces. One registrar (`ModulesServiceProvider`) reads `config/modules.php`, registers a module's own provider when it has one and mounts whichever route files it ships | No module package dependency and no empty boilerplate: a module gets a provider only when it has something to bind (implemented in Phase 3). |
| Money | Shared `Money` value object, integer arithmetic, VND precision 0 | No floating point. |
| Time zone | **UTC** for the application, the database session and every stored timestamp; `Asia/Ho_Chi_Minh` (config `shop.display_timezone`) for display and for deciding business days, through `BusinessTime` | Decided in Phase 3 (replaces the earlier local-time proposal). See database-design.md §3. |
| Tests | PHPUnit unit, feature and architecture suites on a MySQL test database (`taphoa_test`) | Locking behaviour must be tested on the real engine, not SQLite. |
| Code quality | Laravel Pint (style), Larastan (static analysis) | Run at every phase gate. |

## 3. Source code structure

```
app/
  Modules/
    <Module>/
      Contracts/          Public interfaces other modules may depend on
      DTOs/               Immutable data objects crossing the module boundary
      Enums/              Status and type enums (backed strings)
      Events/             Domain events raised by this module
      Exceptions/         Typed business exceptions
      Services/           Use cases; implement the Contracts; own the transaction
      Actions/            Single-purpose operations reused by services
      Repositories/       Only where queries are complex or reused
      Models/             Eloquent models of the tables this module owns
      Policies/           Authorisation rules for this module's resources
      Listeners/          Reactions to events (own or other modules')
      Jobs/               Queued and scheduled work
      Http/
        Controllers/
          Storefront/     Customer-facing controllers
          Admin/          Back-office controllers
          Pos/            POS controllers
        Requests/         Form Requests (validation + authorisation hook)
        Resources/        JSON shapes for AJAX responses
      Routes/
        storefront.php  admin.php  pos.php  webhook.php
      Providers/
        <Module>ServiceProvider.php   Optional: bindings, events, policies, schedule
  Shared/
    Money/  Sequences/  Audit/  Exceptions/  Http/ (request id, JSON envelope, health)
    Support/ (BusinessTime, TextFolder)  Modules/ (module registrar)
    Added when first needed: Quantity/, Idempotency/, Media/, lock helpers
    Contracts/   Narrow cross-module ports (e.g. OrderPaymentPort)
    Enums/       Enums used by several modules (Channel, ActorType)
bootstrap/providers.php       Registers the shared kernel and the module registrar
config/                        Framework config + config/modules/*.php
database/
  migrations/                  All migrations, in dependency order, prefixed by area
  seeders/                     Reference data and permission catalogue
  factories/
resources/
  views/
    storefront/  admin/  pos/  emails/  components/ (shared Blade components)
  js/   storefront/  admin/  pos/  shared/
  css/  storefront/  admin/  pos/
  lang/vi/                     All user-facing text
tests/
  Unit/<Module>/  Feature/<Module>/  Architecture/
```

Notes:

- A module contains only the folders it needs. `Slider` has no Actions or Repositories; `Sales` has no Models.
- **Migrations are central**, not per module: foreign keys cross module boundaries and need one global order.
- **Views are central**, grouped by interface then module (`resources/views/admin/order/…`), because layouts and components are shared per interface.
- Modules: Auth, Customer, Admin, Role, Category, Brand, Product, Pricing, Inventory, Supplier, Cart, Sales, POS, Order, Payment, Credit, Promotion, Slider, Notification, Report, Setting.

## 4. Layers and call rules

```
Route → Middleware → Controller → Form Request → Policy
                         │
                         ▼
                      Service  (use case, transaction boundary)
                    ┌────┴─────────────┐
                    ▼                  ▼
                 Actions          other modules' Contracts
                    │
            Models / Repositories
                    │
                  MySQL
        after commit: Events → Listeners → Jobs (queue)
```

| Layer | Does | Must not |
|---|---|---|
| **Controller** | Receive the request, call **one** service method, turn the result into a view, redirect or JSON | Contain business rules, open transactions, query models of other modules, call Actions directly |
| **Form Request** | Validate shape and format; call the policy via `authorize()` | Check business state (stock, balance) — that belongs to the service |
| **Policy** | Decide whether this user may do this action on this resource | Change data |
| **Service** | Implement a use case end to end: load, check business rules, open the transaction, call actions and other modules' contracts, raise events. It is the module's public API | Know about HTTP, sessions or views; return Eloquent models across module boundaries (returns DTOs) |
| **Action** | One reusable business operation with one public method (`AllocateStockFefo`, `PostCreditTransaction`, `RecalculateOrderPaymentStatus`) | Open its own transaction (it runs inside the caller's); be called from outside its module |
| **Repository** | Encapsulate non-trivial or reused queries (catalogue search, FEFO batch selection with locks, price lookup, reports) | Wrap simple `find`/`save` — plain Eloquent is used for those |
| **Model** | Table mapping, relations, casts, scopes | Business workflows; be used outside its module |
| **DTO** | Carry data between layers and modules, immutable and typed | Hold behaviour |

When to add an Action or Repository: only when it removes duplication or isolates a hard piece. A simple CRUD use case is Controller → Service → Model.

## 5. Module boundaries

1. A module is used by others **only** through interfaces in its `Contracts/` (bound in its service provider) and the DTOs/enums/events they mention.
2. No module touches another module's Models or tables. Database foreign keys across modules are fine and wanted; the code on each side still uses ids and contracts.
3. Dependency direction is fixed: channels → Sales → core → catalogue/parties → foundation (diagram in architecture-diagrams/01).
4. Where a lower module must tell a higher one something inside the same transaction (Payment must update an order's paid amount), it calls a **port** interface declared in `app/Shared/Contracts` and implemented by the higher module. That removes the compile-time cycle.
5. **Report** may read any table through its own read-only query classes; it never writes business tables.
6. Presentation composition (a product card needs Product + Pricing + Inventory data) happens in view-model/query services of the interface layer, not by making Product depend on Pricing.
7. Architecture tests enforce rules 1–3 automatically (a test fails if `Modules\X` imports `Modules\Y\Models` or a non-contract class).

## 6. Communication between modules

| Mechanism | Use when | Examples |
|---|---|---|
| **Direct call to a Contract** (synchronous, same transaction) | The result is needed now, or the effect must be atomic with the caller's work | Sales → Pricing (resolve), Sales → Inventory (reserve/issue), Sales → Credit (post debt), Payment → OrderPaymentPort |
| **Domain event, queued listener** (after commit, asynchronous) | A side effect that may be delayed or retried and must not fail the business operation | `OrderPaid` → notify admin; `StockLevelChanged` → refresh caches; `OrderCompleted` → update summaries |
| **Domain event, synchronous listener** | Rare: cheap in-process reaction with no I/O | Audit entry for an event |

Rules for events:

- Named in the past tense, carry ids and a few scalar facts, not models.
- Always dispatched **after the transaction commits**; a rolled-back operation emits nothing.
- Listeners are idempotent (a job may run twice) and never throw back into the business flow.
- Stock, money and debt are **never** updated by event listeners. Those are direct calls inside the transaction; an event that is lost or late must not be able to leave the books inconsistent.

Event catalogue: architecture-diagrams/06.

## 7. Jobs and scheduling

Queue: database driver, one worker process (more can be added), `after_commit` enabled, retries with back-off, failures in `failed_jobs`.

| Kind | Jobs |
|---|---|
| Queued from events | Send email, send Zalo message, create in-app notification, rebuild day summary, invalidate catalogue cache |
| Scheduled | Expire unpaid gateway orders (every minute); query pending gateway transactions (every 5 minutes); expiry/low-stock scan (daily); purge guest carts, expired idempotency keys, old sessions (daily); reconciliation checks (nightly); rebuild yesterday's summaries (nightly) |
| On demand | Report exports |

Jobs call services; they contain no business rules of their own.

## 8. Authorisation

- Two guards: `customer` (storefront) and `admin` (admin and POS), with separate login pages, session keys and password brokers.
- Permissions are codes `module.action`, seeded from a catalogue in code. Roles group permissions; admins get roles.
- `Gate::before` grants everything to `is_super_admin`. Otherwise a gate per permission code checks the admin's cached permission set (cache invalidated when roles change).
- **Policies** per resource translate actions into permission checks plus resource rules (e.g. a customer may view only their own order; an order may be cancelled by its owner only while PENDING).
- Enforcement points: route middleware (`can:` / area guard), `FormRequest::authorize()`, and again inside services for sensitive operations (discount limits, write-offs) so a rule cannot be bypassed by a different entry point.
- Menus and buttons are hidden with the same gates, but hiding is never the control.

## 9. Transactions, locking, idempotency

- The **service method** that implements a use case opens the transaction (`TransactionRunner` in Shared, with deadlock retry). Actions and other modules' contracts called inside join it.
- Rows to be changed are read with `lockForUpdate()` in the global order defined in database-design.md §8.
- Write endpoints that can be double-submitted accept an idempotency key (`Idempotency-Key` header or hidden field); the Shared guard stores the result and replays it.
- Document codes are taken from `document_sequences` at the end of the transaction to keep that lock short.

## 10. Errors and validation

| Kind | Handling |
|---|---|
| Input errors | Form Request → field messages (422 for AJAX, redirect back for forms) |
| Business rule violations | Typed exceptions extending a shared `BusinessException` with a stable code and a Vietnamese message key; rendered centrally as a message (409/422) |
| Authorisation | 403 page or JSON |
| Unexpected | Logged with a request id; generic error page; the transaction is rolled back |

AJAX responses share one envelope: `{ success, message, data, errors }`.

## 11. Frontend structure

- **Storefront**: Blade layout and components reproducing the supplied design (header, product card, price, quantity stepper, mini-cart, modal, tabs…). jQuery modules per feature (`cart.js`, `product.js`, `checkout.js`, `search.js`) talking to JSON endpoints.
- **Admin**: one layout with sidebar; pages are server-rendered tables and forms, with AJAX for lookups, inline actions and modals.
- **POS**: one full-screen page; a jQuery state module holds the bill in memory, calls quote and checkout endpoints, and prints the receipt from a print-only template.
- All text through `lang/vi`. Money and dates formatted by shared Blade directives and one JS helper so both sides agree.
- CSRF token on every AJAX request; output escaped by default; rich text sanitised on save.

## 12. Caching

| Cached | Invalidated by |
|---|---|
| Settings | Setting saved |
| Category tree, menus, featured categories, sliders, banners | Their own change events |
| Admin permission sets | Role or assignment change |
| Current price rows per unit and list | `PriceChanged` |
| Stock state per selling unit for listings | `StockLevelChanged`, `StockConverted` |

Never cached: anything read inside a sale transaction. Placement always reads prices and stock from the database under lock.

## 13. Security

Hashed passwords (bcrypt/argon), login throttling and `auth_login_logs`, session regeneration on login, CSRF, strict output escaping, validated uploads (type, size, re-encoded images), mass-assignment protection, encrypted secrets, signed and verified gateway callbacks, HTTPS-only cookies in production, security headers, least-privilege permissions, audit log for sensitive actions, no customer can reach another customer's data (policies on every customer-owned resource).

## 14. Observability and operations

- Structured logs with request id, user and module; separate channels for payments and for inventory reconciliation.
- Health view for admins: queue backlog, failed jobs, last scheduler run, reconciliation results.
- Deployment: PHP-FPM/Apache web process, one queue worker, cron running the scheduler every minute, MySQL with daily backups (architecture-diagrams/07).

## 15. Testing strategy

| Level | Focus |
|---|---|
| Unit | Money arithmetic, price resolution (tiers, fallback, validity), discount allocation, FEFO ordering within a unit, proportional cost consumption (exact to the last unit), conversion arithmetic (divisibility, quantity and cost preservation), status machines, payment-status formula |
| Feature (HTTP + DB) | Place online order, POS checkout, order with two units of one product, shortage in one unit, cancel, return, payments, callbacks, repayment, receipt posting in several units, stock conversion and its reversal, adjustments, permissions |
| Concurrency | Parallel orders for the last units of one unit; a sale racing a conversion of the same balance; double-submitted conversion; parallel repayments; duplicate callbacks; double-submitted checkout |
| Architecture | Module boundary rules; controllers do not use models of other modules |
| Reconciliation | Projections equal their ledgers after scenario runs |

## 16. Avoided on purpose

- No repository-per-model, no interface for classes with a single in-module use.
- No event sourcing or CQRS; ledgers are append-only tables, summaries are simple rebuildable projections.
- No microservices, message broker or separate API layer.
- No generic "entity-attribute-value" storage beyond product attributes, where it is the requirement.
- No client-side framework or build-time templating beyond Vite bundling.

## 17. Key architectural decisions

| # | Decision |
|---|---|
| ADR-01 | Modular monolith with plain namespaces and per-module service providers |
| ADR-02 | Sales engine as the only writer of new orders, shared by all channels |
| ADR-03 | Stock, money and debt change only by direct calls inside the sale transaction; events only for side effects |
| ADR-04 | Append-only ledgers (inventory, payments, credit, prices) with single-writer cached projections and reconciliation |
| ADR-05 | Each packaging unit of a variant (`product_variant_units`) is priced, scanned, purchased, **stocked** and sold independently. Stock is held per batch and unit; quantities are whole numbers. A per-variant reconciliation basis (integer factors) is used only for checking and reporting (revised in the Phase 2 correction) |
| ADR-06 | Actual batch cost under FEFO for COGS, per batch and unit; each unit balance carries a total cost that is consumed proportionally and exactly; cost snapshot per allocation. FEFO applies within the requested unit |
| ADR-07 | Accrual revenue at hand-over (`revenue_date`); cash and debt reported from their own ledgers |
| ADR-08 | Credit is a ledger posting, not a payment method |
| ADR-09 | Four independent order status columns |
| ADR-10 | UTC `DATETIME` storage; display and business-day boundaries in the shop time zone through one `BusinessTime` service; business dates stored as `DATE` columns (revised in Phase 3) |
| ADR-11 | Own lightweight RBAC on Gates/Policies; two guards |
| ADR-12 | Database drivers for session, cache and queue, replaceable by configuration |
| ADR-13 | Cross-module upward calls through ports in the shared kernel; boundaries enforced by architecture tests |
| ADR-14 | Central migrations and views; module-local code |
| ADR-15 | Stock moves between units only through an explicit, immutable, idempotent conversion document inside one batch, preserving quantity (in the basis) and cost; the system never converts silently to fulfil a sale |
