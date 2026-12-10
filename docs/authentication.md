# Authentication

Implemented in Phase 4 (`Auth`, `Admin`, and `Customer` modules).

## 1. Guards and Providers

Configured in [config/auth.php](../config/auth.php):

| Guard | Driver | Provider | Model | Password Broker |
|---|---|---|---|---|
| `customer` (default) | `session` | `customers` | `App\Modules\Customer\Models\Customer` | `customers` (`customer_password_reset_tokens`) |
| `admin` | `session` | `admins` | `App\Modules\Admin\Models\Admin` | `admins` (`admin_password_reset_tokens`) |

Customer accounts and admin accounts are completely separate identities with separate login pages, password reset flows, and session lifecycles.

## 2. Customer Authentication

Routes (`app/Modules/Auth/Routes/storefront.php`, `app/Modules/Customer/Routes/storefront.php`):

- **Registration** (`GET/POST /register`): requires `name`, `phone` (unique), optional `email` (unique), `password` (minimum 8 chars with letters and numbers, confirmed). Assigns the registration-default `RETAIL` customer group automatically, generates a `KH-...` code via `SequenceGenerator`, records the initial row in `customer_group_histories`, and logs the customer in.
- **Login** (`GET/POST /login`): accepts **phone number or email** in `identifier`, plus `password` and `remember`. Checks `CustomerStatus::ACTIVE` (and excludes the system walk-in record). Throttled at 5 attempts per 60 seconds per identifier + IP. Regenerates the session on success, updates `last_login_at`, and records every attempt in `auth_login_logs`.
- **Logout** (`POST /logout`): logs out `customer` guard, invalidates session, regenerates CSRF token.
- **Forgot / Reset Password** (`GET/POST /forgot-password`, `GET/POST /reset-password/{token}`): uses Laravel's `customers` password broker (`customer_password_reset_tokens`). Note: phone/Zalo OTP recovery depends on an external SMS/ZNS provider (`D-02`) and is not active until that provider is configured.
- **Account & Password Change** (`GET/PUT /account`, `GET/PUT /account/password`): guarded by `auth:customer` and `active.account`. Password change validates `current_password:customer` and regenerates the session.

## 3. Admin & Manager Authentication

Routes (`app/Modules/Auth/Routes/admin.php`, `app/Modules/Admin/Routes/admin.php`):

- **Login** (`GET/POST /admin/login`): accepts **email or phone** in `identifier`, plus `password` and `remember`. Checks `AdminStatus::ACTIVE`. Throttled at 5 attempts per 60 seconds per identifier + IP. Regenerates session on success, updates `last_login_at` and `last_login_ip`, and logs to `auth_login_logs`.
- **Logout** (`POST /admin/logout`): logs out `admin` guard, invalidates session, regenerates CSRF token.
- **Forgot / Reset Password** (`GET/POST /admin/forgot-password`, `GET/POST /admin/reset-password/{token}`): uses Laravel's `admins` password broker (`admin_password_reset_tokens`).
- **Own Profile & Password Change** (`GET/PUT /admin/profile`, `PUT /admin/profile/password`): allows updating name, email, phone, avatar (`avatars/admins` on `public` disk), and password.

## 4. Session & Account Status Security

- `EnsureActiveAccount` middleware (`active.account`) verifies on every authenticated request that the customer (`ACTIVE`, non-walk-in) or admin (`ACTIVE`) has not been locked/disabled mid-session. If disabled, the user is logged out immediately and redirected to their respective login page.
- `bootstrap/app.php` routes unauthenticated `/admin/*` and `/pos/*` requests to `admin.login` and storefront requests to `login`.
- All passwords use Laravel's `hashed` cast; `password_changed_at` is recorded on password changes/resets.
