# Authorization

Implemented in Phase 4 (`Role`, `Admin`, and `Customer` modules).

## 1. Enforcement Architecture

Authorization is enforced server-side at three layers; hiding UI elements is purely cosmetic:

1. **Route middleware:** `auth:admin`, `active.account`, and `permission:<code.action>` (`App\Modules\Role\Http\Middleware\EnsureAdminPermission`).
2. **Policies:** `RolePolicy`, `AdminPolicy`, and `CustomerPolicy`, evaluated explicitly via `Gate::forUser($actor)->authorize(...)` on resource mutations.
3. **Service layer:** `RolePermissionService`, `AdminManagementService`, and `CustomerService` enforce invariants (protecting Super Admin, protecting system roles, blocking self-disable, requiring a reason for customer group changes, protecting the walk-in customer) inside database transactions.

## 2. Authority Model

`Gate::before` in `App\Modules\Role\Providers\RoleServiceProvider`:

1. If the user implements `App\Shared\Contracts\AuthorizableAdmin` and `! $user->isActiveAdmin()`, **deny immediately** (`false`).
2. If `$user->isSuperAdmin()`, **grant all abilities** (`true`). Super Admin holds the highest authority across the system and cannot be disabled, deleted, or stripped of privileges by other admins.
3. For direct `module.action` permission checks (no model argument, contains `.`), delegate to `PermissionChecker::adminHasPermission($user->adminId(), $ability)`.

## 3. Policies

- **`AdminPolicy`:**
  - `viewAny`: requires `admin.view`
  - `create`: requires `admin.create`
  - `update`: only a Super Admin may edit another Super Admin; otherwise requires `admin.update`
  - `toggleStatus`: cannot target a Super Admin or self; requires `admin.update`
- **`RolePolicy`:**
  - `viewAny`: requires `role.view`
  - `create`: requires `role.manage`
  - `update`: cannot modify `SUPER_ADMIN`; requires `role.manage`
  - `delete`: cannot delete `is_system` roles; requires `role.manage`
- **`CustomerPolicy`:**
  - `viewAny` / `view`: admin with `customer.view` or `customers.manage` (customers may only view themselves)
  - `changeGroup`: **only an active Admin** with `customer.change_group` or `customers.manage` (and never on the walk-in customer). Customers cannot change their own group and there are no automatic upgrades.
  - `updateStatus`: admin with `customer.update` or `customers.manage` (never on walk-in).

## 4. Customer Group Change Audit

Every customer group change via `CustomerService::changeGroup()`:
- Requires a non-empty `reason`.
- Writes an append-only row in `customer_group_histories` (`customer_id`, `from_group_id`, `to_group_id`, `changed_by_admin_id`, `reason`, `created_at`).
- Writes an entry in `audit_logs` (`module = Customer`, `action = customer.group_changed`, old/new group IDs, reason, actor, request ID).
