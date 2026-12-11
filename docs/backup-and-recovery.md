# Backup and Recovery Guide

The database is the system of record: orders, payments, the stock ledger, credit ledger and audit logs are append-only and cannot be rebuilt from anything else. Files (`storage/app`, uploaded images) and `.env` are the only other state.

## 1. What to back up

| Item | How | Frequency | Retention (suggested) |
|---|---|---|---|
| MySQL database `taphoa` | `mysqldump` (logical) and/or binary log for point-in-time | Full daily; binlog continuous | 14 daily, 8 weekly, 6 monthly |
| `storage/app/public` (images) | `rsync`/snapshot | Daily | as DB |
| `.env` | Copy to a secrets store (never to git) | On every change | latest 5 |
| Code | Git tag per release | Per release | forever |

## 2. Database backup

```bash
# consistent, no table locks for InnoDB
mysqldump --single-transaction --routines --triggers --events \
  --default-character-set=utf8mb4 -u backup_user -p taphoa | gzip > taphoa-$(date +%F-%H%M).sql.gz
```

Cron example (02:30 daily) writing to a directory on a different disk/host, followed by an offsite copy and deletion of old files. Create a `backup_user` with `SELECT, LOCK TABLES, SHOW VIEW, EVENT, TRIGGER` only. Encrypt offsite copies (they contain customer PII).

On Windows/XAMPP: `C:\xampp\mysql\bin\mysqldump.exe` from Task Scheduler.

## 3. Restore (recovery procedure)

1. Put the site in maintenance mode: `php artisan down --secret=<token>`.
2. Stop queue workers (`supervisorctl stop taphoa-worker:*`) and disable the scheduler cron.
3. Create an empty database and restore into it first (never over production blindly):
   `gunzip < taphoa-YYYY-MM-DD.sql.gz | mysql -u root -p taphoa_restore`.
4. Run the **reconciliation checks** (section 5) against `taphoa_restore`.
5. Switch `DB_DATABASE` (or rename databases), `php artisan config:cache`, `php artisan migrate --force` (applies migrations newer than the backup).
6. Restore `storage/app/public` if needed; `php artisan storage:link`.
7. Start workers and scheduler, `php artisan up`.
8. Gateway events missed during the outage: run `php artisan payments:query-pending` (asks MoMo/ZaloPay for the real status of pending payments); import the bank statement again for bank transfers (re-import is idempotent).
9. Failed/missed notifications: `php artisan notifications:retry-failed`.

Point-in-time recovery: restore the last full dump, then replay binlogs up to just before the incident (`mysqlbinlog --stop-datetime=...`).

## 4. Restore drills

Restore a recent dump to a scratch database at least once a month and run the checks below. A backup that has never been restored is not a backup. **No restore drill has been performed yet in this project** (no production environment exists).

## 5. Integrity checks after any restore

The automated reconciliation tests (`tests/Feature/Qa`) encode these invariants; run the equivalent SQL on the restored copy:

- Stock balance per batch/unit = Σ inventory ledger; reserved = Σ active reservations.
- Customer credit balance = Σ credit ledger = Σ open debts.
- `orders.paid_amount` = Σ succeeded payments; `orders.cost_total` = Σ allocation costs.
See [qa-financial-inventory.md](qa-financial-inventory.md) for details and [database-validation.md](database-validation.md) for the summary.

## 6. Disaster scenarios

| Scenario | Action |
|---|---|
| Accidental data deletion | Restore to scratch DB, export affected rows, re-insert (ledgers are append-only: correct by compensating entries, never edit history) |
| Corrupt/lost server | New server per [deployment.md](deployment.md), restore DB + storage + `.env` |
| Leaked secret | Rotate in `.env`/provider console, `config:cache`, restart workers; rotate `APP_KEY` only if session/encrypted data compromised |
| Worker down | Orders unaffected; emails/Zalo are delayed; restart worker, `notifications:retry-failed` |
