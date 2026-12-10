# Module Analysis

The system is a modular monolith: one Laravel application, one database, with business code split into modules that own their data and expose a small public interface. This document defines responsibilities, ownership and dependency direction. Folder structure and class design belong to the architecture phase.

## 1. Modules and responsibilities

### Foundation

| Module | Responsibility | Owns (data) |
|---|---|---|
| **Shared** (kernel, not a business module) | Money and quantity value objects, rounding, document-number generator, idempotency helper, audit-log writer, base exceptions, shared enums | audit log, number sequences, idempotency keys |
| **Setting** | Store profile and typed configuration read by other modules | settings |
| **Auth** | Login, logout, password reset, throttling for two guards (customer, admin) | password reset tokens, sessions |
| **Admin** | Back-office user accounts (super admin, managers, staff), own profile | admin users |
| **Role** | Roles, permissions, assignment, policy/gate registration | roles, permissions, pivots |
| **Notification** | Channels (email, Zalo, in-app), templates, queued delivery, delivery log. Listens to events from other modules | notifications, delivery log |

### Catalog

| Module | Responsibility | Owns |
|---|---|---|
| **Category** | Category tree, featured categories for the homepage | categories |
| **Brand** | Brands | brands |
| **Product** | Products, variants, attributes and values, selling units, barcodes, images, shelf-life rules, catalog search and filtering | products, variants, attributes, units, barcodes, images |
| **Slider** | Hero slides and banner positions | slides, banners |

### Commercial core

| Module | Responsibility | Owns | Source of truth for |
|---|---|---|---|
| **Customer** | Customer accounts, groups, addresses, wholesale requests, credit-enabled flag | customers, customer groups, addresses, group requests | who the buyer is and which group they are in |
| **Pricing** | Price lists, list-to-group assignment, variant prices, quantity tiers, price history, price resolution | price lists, price rows (versioned) | **the selling price** |
| **Promotion** | Coupons, sale campaigns, free-shipping rule, discount calculation, usage tracking | promotions, coupons, usages | discounts |
| **Supplier** | Suppliers, purchase orders | suppliers, purchase orders | — |
| **Inventory** | Batches, goods receipts, FEFO allocation, reservation, issue, release, return-in, adjustments, movement ledger, cost history, stock alerts | batches, movements, allocations, receipts, adjustments, cost history | **stock quantity and stock cost** |
| **Cart** | Online cart (guest and customer), merge on login, validation | carts, cart items | — |
| **Sales** | The channel-independent sales engine: builds a priced quote from lines + buyer + channel, and executes "place sale" (orchestrates Pricing → Promotion → Inventory → Order → Payment → Credit in one transaction). Also owns revenue/COGS recognition rules | no business tables of its own | **how a sale is calculated and committed** |
| **Order** | The order record: header, lines, snapshots, status machine, status history, cancellation, returns | orders, order items, status history, returns | **what was sold, to whom, at what price and cost** |
| **Payment** | Payment methods, payment rows, gateway adapters (MoMo, ZaloPay, bank transfer), callbacks, refunds, cash shifts | payments, gateway transactions, refunds, shifts | **money received and refunded** |
| **Credit** | Customer debt ledger, balance, repayment allocation, adjustments, ageing | ledger entries, repayment allocations | **what customers owe** |
| **POS** | Cashier interface and its use cases: product lookup, parked bills, checkout screen, receipt, shift screens. Calls Sales | parked bills | — |
| **Report** | Read-only queries and exports over the other modules' data; dashboard figures | (optional summary tables) | — |

### Sales versus Order

The master instructions list both. The split used here:

- **Order** is the *record and its lifecycle* — a durable document with a status machine.
- **Sales** is the *process* — the one place where a set of lines becomes a committed order, used identically by the website checkout, the POS checkout and admin-created orders.

This is what makes "both channels use one shared sales and order core" true in code: Cart and POS are thin channel front-ends; neither calculates totals, touches stock or writes orders on its own.

## 2. Dependency rules

1. Dependencies point one way, from channels down to the core and from the core down to the catalog and foundation:

   `POS, Cart, storefront/admin controllers → Sales → Order, Payment, Credit, Inventory, Promotion, Pricing → Product, Customer → Category, Brand, Setting, Shared`

2. A module is used only through its public service interfaces (contracts) and DTOs. No module queries another module's tables or uses its Eloquent models directly. **Report** is the one deliberate exception, and it is read-only.
3. Reactions that are not part of the business transaction go through domain events and queued listeners (notifications, cache invalidation, dashboards).
4. Anything that must be atomic with the sale (stock, order, payment, ledger) is a direct synchronous call inside the Sales transaction — never an event, because a lost or delayed event would leave money or stock inconsistent.

```mermaid
flowchart TD
    subgraph Channels
        WEB[Storefront controllers]
        POS[POS]
        ADM[Admin controllers]
        CART[Cart]
    end
    SALES[Sales engine]
    subgraph Core
        ORDER[Order]
        PAY[Payment]
        CREDIT[Credit]
        INV[Inventory]
        PROMO[Promotion]
        PRICE[Pricing]
    end
    subgraph Catalog_and_parties
        PROD[Product]
        CUST[Customer]
        SUP[Supplier]
        CAT[Category / Brand]
    end
    subgraph Foundation
        SET[Setting]
        SHARED[Shared kernel]
        AUTH[Auth / Admin / Role]
    end
    NOTI[Notification]
    REP[Report]

    WEB --> CART
    WEB --> SALES
    POS --> SALES
    ADM --> SALES
    CART --> PRICE
    CART --> PROD
    SALES --> PRICE
    SALES --> PROMO
    SALES --> INV
    SALES --> ORDER
    SALES --> PAY
    SALES --> CREDIT
    PROMO --> PRICE
    PRICE --> PROD
    PRICE --> CUST
    INV --> PROD
    INV --> SUP
    ORDER --> CUST
    CREDIT --> CUST
    PROD --> CAT
    Core --> SHARED
    Core --> SET
    Channels --> AUTH
    Core -. events .-> NOTI
    REP -. read only .-> Core
```

## 3. Data ownership highlights

| Data | Owner | Others get it by |
|---|---|---|
| Customer group and assigned price list | Customer (group), Pricing (list assignment) | `PricingContext` DTO built from customer id |
| Selling price | Pricing | `PriceResolver::resolve(variant, quantity, buyer, time)` returning price + explanation |
| Price paid on an order | Order (snapshot) | read from order line; never recomputed |
| Stock on hand / available | Inventory | `StockQuery::availability(variants)` |
| Batch cost | Inventory | returned in allocation results; copied to Order as snapshot |
| Order totals | Order (stored), calculated by Sales | read from order |
| Paid amount | Payment (rows) with cached total on Order | Payment service updates the cache through an Order contract |
| Debt balance | Credit (ledger) with cached balance on Customer | Credit service updates the cache through a Customer contract |
| Permissions | Role | Laravel Gates/Policies |

Cached values (variant stock totals, order paid amount, customer balance) each have exactly one writer — the owning module — and a reconciliation check comparing cache with ledger.

## 4. Potential circular dependencies and how they are avoided

| Risk | Why it appears | Resolution |
|---|---|---|
| Order ↔ Payment | Payment must update the order's payment status; Order wants to show payments and request refunds on cancel | Payment depends on a narrow `OrderPaymentPort` contract defined in Shared and implemented by Order. Order does not call Payment; cancellation refunds are orchestrated by Sales. |
| Order ↔ Inventory | Order transitions trigger issue/release; Inventory records order references | Inventory knows only a generic source reference (type + id). Sales/Order lifecycle actions call Inventory; Inventory never calls Order. |
| Order ↔ Credit | Completion posts debt; repayments settle orders | Credit stores order references and reports settlement through the same `OrderPaymentPort`; Order never calls Credit. |
| Payment ↔ Credit | A debt repayment is both a payment and a ledger entry | One use case in Credit ("record repayment") calls Payment to create the money row, then writes the ledger. Payment does not know Credit. |
| Pricing ↔ Promotion | Promotions discount prices; some promotions depend on price list | Promotion depends on Pricing output. Pricing has no knowledge of promotions. Sales combines them in a fixed order: price → line promotions → order promotions → shipping. |
| Pricing ↔ Customer | Price depends on group; customer screen shows price list | Pricing reads customer group through a Customer contract. Customer screens obtain the list name through Pricing's query service at the controller/view level. |
| Product ↔ Inventory / Pricing | Product pages show stock and price; stock and prices belong to variants | Product never calls them. Storefront view-models compose Product + Pricing + Inventory data in a presentation-level query service. |
| Cart ↔ Sales | Checkout needs the cart; cart totals need the same calculation | Cart calls Sales' quote function for totals (read-only). Sales receives plain line DTOs and does not know Cart exists. |
| Notification ↔ everything | Many modules notify | Notification only listens to events; no business module depends on it. |

## 5. Shared services

| Service | Used by | Purpose |
|---|---|---|
| Money / Quantity value objects | all commercial modules | exact arithmetic, single rounding rule |
| Document number generator | Order, Payment, Inventory, Supplier, Credit | gap-tolerant, concurrency-safe codes per document type and day |
| Idempotency guard | Sales, Payment callbacks | one result per client key |
| Transaction + lock helper | Sales, Inventory, Payment, Credit | consistent lock ordering: customer → order → batches (by id) |
| Audit logger | Admin-facing actions in all modules | actor, action, before/after |
| Settings reader | all | typed, cached configuration |
| Media storage | Product, Category, Brand, Slider | image upload, resize, cleanup |
| Event bus (Laravel events) | all | decoupled side effects |

## 6. Common business operations (cross-module use cases)

| Operation | Orchestrator | Modules touched (in order) | Atomic? |
|---|---|---|---|
| Quote a cart / POS bill | Sales | Product → Pricing → Promotion → Inventory (availability only) | read-only |
| Place online order | Sales | Pricing → Promotion → Inventory (reserve) → Order → Payment (pending) → Cart (clear) | yes |
| POS checkout | Sales | Pricing → Promotion → Inventory (allocate + issue) → Order (completed) → Payment → Credit | yes |
| Confirm payment (gateway callback / manual) | Payment | Payment → Order (paid amount) → event `OrderPaid` | yes |
| Ship / complete order | Order lifecycle (via Sales) | Inventory (issue) → Order → Credit (post debt if on credit) | yes |
| Cancel order | Sales | Order → Inventory (release / return-in) → Promotion (give back usage) → Payment (refund obligation) | yes |
| Return and refund | Sales | Order (return doc) → Inventory (return-in / loss) → Credit (reduce debt) → Payment (refund) | yes |
| Record debt repayment | Credit | Payment → Credit ledger → Order (settlement) → Customer (balance) | yes |
| Goods receipt | Inventory | Supplier (PO progress) → Inventory (batch, movement, cost history) | yes |
| Stock adjustment / write-off | Inventory | Inventory | yes |
| Change customer group | Customer | Customer → audit → event | yes |
| Change price | Pricing | Pricing (close old row, insert new) → audit → cache invalidation event | yes |

## 7. Attention points for the six critical modules

- **Pricing** — pure and deterministic: same inputs, same answer, no side effects. Heavily unit-tested. Results are cacheable per (variant, list) and invalidated by price-change events. It must return an explanation so support staff can answer "why this price".
- **Sales** — the only writer of new orders. Holds the calculation order, the transaction boundary and the lock order. Must be idempotent per client request.
- **Inventory** — the only writer of stock. All quantity changes go through a movement. Concurrency is handled with row locks on batches taken in id order; overselling is impossible by construction and guarded by a check constraint.
- **Order** — immutable commercial snapshot plus a strict status machine. No price or cost is ever read back from Pricing or Inventory after placement.
- **Payment** — append-only money rows; gateway adapters behind one interface so MoMo/ZaloPay can be added or switched off without touching Sales. Callbacks are idempotent and signature-checked.
- **Credit** — append-only ledger; the balance is a projection. Debt appears only at hand-over. Every manual intervention is permissioned and audited.
