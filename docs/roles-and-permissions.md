# Roles and Permissions

Implemented in Phase 4 (`Role` module).

## 1. Data Model

- `roles`: `id`, `code` (unique), `name`, `description`, `is_system`
- `permissions`: `id`, `code` (`module.action`, unique), `module`, `name`, `description`
- `role_permissions`: composite PK (`role_id`, `permission_id`)
- `admin_roles`: composite PK (`admin_id`, `role_id`)

Permission sets for each admin are cached under `role.admin_permissions.<adminId>` (TTL 3600s) and invalidated automatically whenever `RolePermissionService::syncAdminRoles()` or `RolePermissionService::updateRole()` runs.

## 2. Seeded System Roles

Seeded idempotently by `Database\Seeders\RolePermissionSeeder`:

| Code | Name | System? | Purpose |
|---|---|---|---|
| `SUPER_ADMIN` | Super Admin | Yes | Full authority across all modules (`is_super_admin` bypasses checks). |
| `MANAGER` | Quản lý cửa hàng | Yes | Store operations: customers, products, pricing, promotions, inventory, orders, payments, credit, POS, reports. |
| `CASHIER` | Thu ngân | Yes | POS sales, viewing customers, products, orders, payments. |
| `WAREHOUSE` | Thủ kho | Yes | Inventory viewing, goods receipts, unit conversions, suppliers/purchasing. |
| `ACCOUNTANT` | Kế toán | Yes | Payments, credit management, financial & operational reports. |

Custom roles can be created, edited, and deleted (when not assigned to any admin) from **Admin → Nhân viên & phân quyền → Vai trò & Quyền** (`/admin/roles`).

## 3. Permission Catalogue

Permissions follow `module.action` naming:

| Module | Codes |
|---|---|
| `admin` | `admin.view`, `admin.create`, `admin.update`, `admin.assign_roles` |
| `role` | `role.view`, `role.manage` |
| `customer` | `customer.view`, `customer.update`, `customer.change_group`, `customers.manage` |
| `category` | `category.view` |
| `brand` | `brand.view` |
| `product` | `product.view`, `products.view`, `products.create`, `products.update` |
| `pricing` | `pricing.view` |
| `promotion` | `promotion.view` |
| `inventory` | `inventory.view`, `inventory.receipt.create`, `inventory.convert` |
| `supplier` | `purchase.view` |
| `order` | `order.view`, `orders.view`, `orders.update` |
| `payment` | `payment.view` |
| `credit` | `credit.view`, `credit.manage` |
| `pos` | `pos.sell` |
| `report` | `report.view`, `reports.view` |
| `slider` | `slider.view` |
| `setting` | `setting.view` |
