# Reporting (Phase 10)

Financial and inventory reports, implemented in `app/Modules/Report`. Definitions follow [financial-calculations.md](financial-calculations.md). The dashboard is described in [dashboard.md](dashboard.md).

## 1. Routes and permissions

All routes are under `/admin`, guard `auth:admin`.

| Route | Needs |
|---|---|
| `admin.reports.index` (`/admin/reports`) | `report.view` or `inventory.view` |
| `admin.reports.show` (`/admin/reports/{key}`) | the report's own permission |
| `admin.reports.export` (`/admin/reports/{key}/export`) | `report.export` **and** the report's own permission |

| Group | Reports (`{key}`) | Own permission |
|---|---|---|
| Financial | `revenue`, `gross-profit`, `cogs`, `payments`, `debt`, `refunds`, `product-sales`, `category-sales`, `customer-groups`, `channels` | `report.financial` |
| Inventory | `stock-on-hand`, `stock-valuation`, `batches`, `expiry`, `low-stock`, `movements` | `inventory.view` |

## 2. Design

- Each report is a `ReportDefinition` (columns, filters, one query closure). The same definition feeds the paginated screen (50 rows per page), the totals (a `SUM` over a subquery) and the streamed CSV, so the three cannot disagree.
- Aggregation is done in SQL; nothing is loaded into memory for totals.
- Shared SQL fragments live in `ReportSql` (e.g. `NET_REVENUE`), so the dashboard and the reports use one definition of each figure.
- Filters: date range, `channel`, `q` (search), movement `type`, expiry `days`. A filter a report does not support is ignored.

## 3. Calculation rules

- **Net revenue** = `items_subtotal − items_discount_total − order_discount_amount − returned_amount`, accrued by `orders.revenue_date`. Shipping income is reported separately. Cancelled orders are excluded.
- **COGS** comes from the cost snapshots on the orders (`orders.cost_total`, from allocations at issue time). The current product cost is never used; a test changes the product cost and confirms profit is unchanged.
- **Gross profit** = net revenue − COGS.
- **Collected cash** comes from `payments` by `business_date`, split into `ORDER_PAYMENT` and `DEBT_REPAYMENT`. **Debt repayments are never revenue.**
- **Refunds** are `OUT` payments.
- **Receivables** come from `customer_credit_accounts` and `customer_debts`, with ageing by `opened_at`.
- **Stock valuation** = sum of `inventory_batch_balances.total_cost`.

## 4. Export rules

- The permission is checked before any data is read. Every export is audited as `report.exported`.
- UTF-8 with a BOM so Excel reads Vietnamese correctly. Money is a plain decimal.
- Cells starting with `=`, `+`, `-`, `@`, tab or CR get a leading `'` (formula-injection protection).
- Customer phone and email are masked (for example `*******677`) unless the user has `customer.view`, both on screen and in the file.

## 5. Caching and performance

Nothing financial is cached, so there is no invalidation to get wrong. No migration was added; the existing `orders.revenue_date` and `payments.business_date` indexes serve the queries.

## 6. Known limitations

- Returns are taken from `orders.returned_amount`. There are no return documents or dates yet, so a return reduces revenue on the original order's `revenue_date`, not in the period of the return as `financial-calculations.md` §3 describes.
- Category sales use the product's current category, because order items hold no category snapshot.
- No external payment or notification integration is involved.
