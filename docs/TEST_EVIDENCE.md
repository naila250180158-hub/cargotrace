# Test evidence

Run on your machine and paste the real output below before submitting:

```
php artisan test
```

Paste result here (expected: all tests passing).

Test files: `tests/Feature/{Auth,Shipment,Tracking,Exception,Authorization,Api,ExternalApi,Dashboard}Test.php`, `tests/Unit/EtaServiceTest.php`.
Covered: registration/login, role restrictions (403), lifecycle transitions, terminal status, chronological events, exceptions, delay boundaries (6h/12h), customer data isolation, API error format (401/403/404/422), faked external API success/timeout/empty.
