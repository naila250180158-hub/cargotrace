# Test evidence

Command: `php artisan test`

```
Tests:    148 passed (636 assertions)
```

Test files: `tests/Feature/{Auth,Shipment,Tracking,Exception,Authorization,Api,ExternalApi,Dashboard,Language}Test.php`, `tests/Unit/EtaServiceTest.php`.

Covered: registration/login, role restrictions (403), lifecycle transitions, terminal status, chronological events, exceptions, delay boundaries (6 h / 12 h), customer data isolation, API error format (401/403/404/422), faked external API success/timeout/error/empty, dashboard numbers and map, ID/EN language switching (default Indonesian, switch persists in the session, translated flash messages, audit log and notifications).
