# CargoTrace REST API

Base URL: `http://127.0.0.1:8000/api` · Auth: **Laravel Sanctum bearer token** · Format: JSON.
Import `docs/CargoTrace.postman_collection.json` into Postman (set `base_url`; the *Login* request stores the token automatically).

Always send `Accept: application/json` and `Authorization: Bearer <token>` (except register/login).

## Error format (all errors)
```json
{ "success": false, "message": "The given data was invalid.", "errors": { "field": ["reason"] } }
```
`errors` appears only for 422. No stack traces are ever returned.

| Code | Meaning |
|---|---|
| 200 / 201 | OK / Created |
| 401 | Missing or invalid token |
| 403 | Authenticated but role/ownership does not allow it |
| 404 | Record not found |
| 422 | Validation or business-rule failure (e.g. invalid status transition) |
| 429 | Too many requests (rate limit) |

## Authentication
| Method | Path | Body | Notes |
|---|---|---|---|
| POST | `/register` | name, email, password, password_confirmation | Creates a **customer** (role cannot be chosen) → 201 + token |
| POST | `/login` | email, password | 200 + `{ data: { user, token } }`; wrong credentials → 422 |
| POST | `/logout` | – | Revokes the current token |
| GET | `/user` | – | Current user |

## Shipments
| Method | Path | Who | Notes |
|---|---|---|---|
| GET | `/shipments` | all (customers see only their own) | Query: `search`, `status`, `carrier_id`, `customer_id`, `delayed=1`, `sort` (`shipment_number,current_status,expected_arrival_at,estimated_arrival_at,created_at`), `direction` (`asc/desc`), `per_page` (≤100), `page` |
| POST | `/shipments` | admin, operator | See body below → 201 |
| GET | `/shipments/{id}` | owner / staff | Includes items, events, exceptions, delay info |
| PUT/PATCH | `/shipments/{id}` | admin, assigned operator | Status is **not** changed here (use tracking) |
| DELETE | `/shipments/{id}` | admin | Only while status is `CREATED` |

Create body:
```json
{
  "customer_id": 4, "carrier_id": 1, "origin_id": 1, "destination_id": 3,
  "cargo_type": "Electronics", "weight_kg": 1200.5, "volume_cbm": 8.4,
  "cargo_value": 85000, "cargo_value_currency": "USD",
  "shipping_cost": 4200, "shipping_cost_currency": "EUR",   // optional; amount and currency go together
  "expected_departure_at": "2026-12-01 08:00", "expected_arrival_at": "2026-12-28 18:00",
  "items": [ { "description": "Laptops", "quantity": 100, "weight_kg": 400, "hs_code": "8471.30" } ]
}
```

## Tracking
| Method | Path | Who | Notes |
|---|---|---|---|
| GET | `/shipments/{id}/tracking` | owner / staff | Timeline, oldest first |
| POST | `/shipments/{id}/tracking` | admin, assigned operator | Body: `event_type` (`STATUS_CHANGE`/`LOCATION_UPDATE`/`NOTE`), `status` (for STATUS_CHANGE), `location_id` or `latitude`+`longitude`, `description`, `occurred_at`, `estimated_arrival_at` (optional new ETA) |

Rules → 422: status must follow `CREATED→BOOKED→PICKED_UP→IN_TRANSIT→DELIVERED` (`CANCELLED` only from CREATED/BOOKED); nothing can be added after `DELIVERED`/`CANCELLED`; `occurred_at` cannot be in the future nor earlier than the latest event. Events are never edited or deleted.

## Exceptions
| Method | Path | Who | Notes |
|---|---|---|---|
| GET | `/shipments/{id}/exceptions` | owner / staff | |
| POST | `/shipments/{id}/exceptions` | admin, operator | `type` (CUSTOMS_HOLD, WEATHER_DELAY, PORT_CONGESTION, DAMAGED, MISROUTED, DOCUMENTATION_ISSUE), `severity`, `description`, `detected_at` |
| PATCH | `/exceptions/{id}` | admin, operator | `status` (OPEN→INVESTIGATING→RESOLVED), `resolution_notes` (required for RESOLVED) |

## Reference data & dashboard
| Method | Path | Who |
|---|---|---|
| GET | `/carriers`, `/carriers/{id}` | all |
| POST | `/carriers` | admin |
| GET | `/locations`, `/locations/{id}` | all |
| POST | `/locations` | admin |
| GET | `/dashboard` | all (scoped by role) – totals, by status/carrier, delay & exception rate, KPIs |

## Delay rule (for reference)
Hours late = (delivered_at, or estimated_arrival_at, or now if overdue) − expected_arrival_at.
`≤ 0` on time · `≤ CARGO_DELAY_LOW_MAX_HOURS (6)` LOW · `≤ CARGO_DELAY_HIGH_THRESHOLD_HOURS (12)` MEDIUM · above HIGH.
