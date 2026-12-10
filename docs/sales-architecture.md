# Sales Architecture (Phase 7)

Shared commercial orchestration layer (`App\Modules\Sales`) used by both **ONLINE** and **POS** channels.

## 1. Design Principles
- **No monolithic `SalesService`:** Orchestration is split into focused, single-purpose services and actions:
  - `SaleQuoteService`: Validates customer status, channel eligibility, authoritative unit pricing via `PriceResolver` (never trusts frontend prices), and stock availability via `StockQuery`.
  - `PlaceOnlineOrderAction`: Idempotent online checkout (`PENDING` order, `RESERVED` FEFO inventory, optional `PENDING` gateway payment).
  - `PlacePosOrderAction`: Idempotent POS checkout (`COMPLETED` order, immediate `ISSUED` FEFO inventory with batch cost snapshots, multi-method tendered payments, and optional remainder posted to Credit for credit-enabled non-walk-in customers).
  - `OrderWorkflowCoordinator`: Coordinates status transitions (including debt posting when an online `CREDIT` order completes) and cancellations (including refund obligation creation when net paid > 0).
  - `SalesCoordinator` (`SaleCheckout` contract): Thin facade delegating to the focused actions/services.
- **Strict module boundaries:** Modules communicate strictly via `Contracts`, `DTOs`, `Enums`, and `Events` (`ModuleBoundaryTest`).
