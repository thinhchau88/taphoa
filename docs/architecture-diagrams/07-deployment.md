# Deployment View

Single-server deployment suitable for one store. All parts can be separated later without code changes.

```mermaid
flowchart TB
    subgraph Users
        CU([Customers<br/>browser, mobile])
        ST([Staff<br/>admin browser])
        CA([Cashier<br/>POS browser + barcode scanner + receipt printer])
    end

    subgraph Server[Application server]
        WEB[Web server + PHP 8.2<br/>Laravel application]
        WK[Queue worker<br/>php artisan queue:work]
        SCH[Scheduler<br/>cron every minute]
        FS[(File storage<br/>product images, exports)]
    end

    DB[(MySQL 8<br/>business tables, sessions,<br/>cache, jobs)]
    BK[(Backups<br/>daily dump + binlog)]

    subgraph External
        MOMO[[MoMo]]
        ZP[[ZaloPay]]
        ZALO[[Zalo OA / ZNS]]
        SMTP[[SMTP mail]]
    end

    CU -- HTTPS --> WEB
    ST -- HTTPS --> WEB
    CA -- HTTPS --> WEB
    WEB --> DB
    WEB --> FS
    WK --> DB
    SCH --> DB
    DB --> BK
    WEB -- create payment --> MOMO
    WEB -- create payment --> ZP
    MOMO -- IPN callback --> WEB
    ZP -- IPN callback --> WEB
    SCH -- query pending --> MOMO
    SCH -- query pending --> ZP
    WK -- messages --> ZALO
    WK -- email --> SMTP
```

## Processes

| Process | Role | If it stops |
|---|---|---|
| Web (PHP) | All three interfaces and the webhook endpoints | Site and POS are unavailable |
| Queue worker | Notifications, summaries, cache refresh | Emails/Zalo and summaries are delayed; sales continue |
| Scheduler | Order expiry, gateway polling, stock scans, clean-up, reconciliation | Unpaid orders are not auto-cancelled, alerts are late; sales continue |
| MySQL | All data | Everything stops |

## Requirements

- HTTPS with a public URL (gateways must reach the callback endpoints).
- Clocks synchronised. The application and its database sessions run in UTC whatever the server time zone is; times are shown in `Asia/Ho_Chi_Minh`.
- Daily database backup with restore test; uploaded images included in backups.
- POS station: any modern browser, a keyboard-wedge barcode scanner, an 80 mm receipt printer installed as a system printer.
- Development: PHP 8.2.12 and Node 22 are available; **MySQL 8 must be installed** (the workstation currently has MariaDB 10.4 only) and Composer updated.

## Growth path

| Pressure | Step |
|---|---|
| Slow sessions/cache/queue under load | Switch the three drivers to Redis (configuration only) |
| Heavy reports | Read replica for the Report module, or more summary tables |
| Many images | Object storage behind the same media service |
| More POS stations | No change: POS is a browser client |
