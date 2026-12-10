# Dashboard

Route: `admin.dashboard` (`/admin`), controller `Admin\Http\Controllers\Admin\DashboardController`,
data from the Report module through the `DashboardMetrics` contract (`DashboardData` DTO).

## Date range
`?from=YYYY-MM-DD&to=YYYY-MM-DD`, inclusive shop days (Asia/Ho_Chi_Minh). Invalid or reversed
input falls back to the current month. Presets: Hôm nay, 7 ngày, Tháng này, Tháng trước.

## Sections and permissions
| Section | Permission |
|---|---|
| Revenue, COGS, gross profit, shipping, collected cash, debt | `report.financial` |
| Orders (placed / cancelled / online / POS) | `order.view` |
| Customers (total, new in range) | `customer.view` |
| Stock alerts (low, expiring, expired) | `inventory.view` |

A section the viewer may not see is neither queried nor rendered.

## Definitions (see `financial-calculations.md`)
- Net revenue = items subtotal − discounts − returns, by `revenue_date`; shipping reported separately.
- COGS from order-item cost snapshots, never current product cost.
- Cancelled orders excluded. Debt repayments are cash collected, never revenue.
- Collected cash by `payments.business_date`: sales, debt repayments, refunds paid.
- Outstanding debt = sum of positive customer credit balances.
- Walk-in customer excluded from customer counts.

## Performance
All figures are single-store indexed SQL aggregates computed per request. Money figures are
deliberately **not cached**, so there is nothing to invalidate. Existing indexes
(`orders.revenue_date`, `payments.business_date`) cover the queries.
