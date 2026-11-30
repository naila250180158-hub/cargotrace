# Data dictionary

All tables use `id` (bigint, auto-increment) as primary key unless noted. Every table has `created_at` / `updated_at` unless noted.
Business rules that cannot be expressed in SQL are enforced in the service layer (see `README.md` → *Business rules*).

## users
| Column | Type | Constraints | Meaning |
|---|---|---|---|
| name | string | required | Full name |
| email | string | **unique** | Login |
| password | string | hashed (bcrypt) | Never stored or logged in clear text |
| role | string(20) | indexed, default `customer` | `admin`, `operator`, `customer`. **Not mass assignable.** |
| company, phone | string | nullable | Optional profile data |

## carriers
| Column | Type | Constraints | Meaning |
|---|---|---|---|
| name | string | required | Carrier / shipping line |
| code | string(20) | **unique** | Short code, e.g. `SNL` |
| contact_email, phone | string | nullable | Contact |
| is_active | boolean | default true | Inactive carriers cannot be chosen for new shipments |

## locations
| Column | Type | Constraints | Meaning |
|---|---|---|---|
| name | string | required | e.g. *Port of Rotterdam* |
| code | string(20) | **unique** | UN/LOCODE style, e.g. `NLRTM` |
| type | string(20) | default `port` | `port`, `airport`, `warehouse`, `city` |
| city, country | string | country required, indexed | |
| latitude, longitude | decimal(10,7) | required, validated −90..90 / −180..180 | Stored consistently as decimal degrees (WGS84) |

## shipments
| Column | Type | Constraints | Meaning |
|---|---|---|---|
| shipment_number | string(30) | **unique** | Generated: `CT-YYYYMMDD-XXXX` |
| customer_id | FK → users | restrict on delete | The customer who owns the shipment |
| carrier_id | FK → carriers | restrict | |
| origin_id, destination_id | FK → locations | restrict; must differ | |
| created_by | FK → users | restrict | Operator/admin who created it |
| assigned_operator_id | FK → users | nullable, null on delete | Operator allowed to change it |
| cargo_type | string(100) | | |
| weight_kg, volume_cbm | decimal | > 0 | |
| cargo_value, cargo_value_currency | decimal(15,2), char(3) | nullable | Declared value of the goods and its ISO 4217 currency (must be a code listed in `config/currencies.php`; amount and currency are required together) |
| shipping_cost, shipping_cost_currency | decimal(15,2), char(3) | nullable | Freight price and its own currency (a shipment may use two different currencies) |
| expected_departure_at | datetime | indexed | |
| expected_arrival_at | datetime | indexed, after departure | **The promise** made to the customer |
| estimated_arrival_at | datetime | | **Current ETA**; compared with the promise by the delay rule |
| actual_departure_at | datetime | nullable | Set when status becomes `PICKED_UP` |
| delivered_at | datetime | nullable | Set when status becomes `DELIVERED` |
| current_status | string(20) | indexed | `CREATED, BOOKED, PICKED_UP, IN_TRANSIT, DELIVERED, CANCELLED` — only changed by `TrackingService` |
| deleted_at | datetime | soft delete | Only `CREATED` shipments can be deleted |

Indexes: `(customer_id, current_status)`, `current_status`, `expected_departure_at`, `expected_arrival_at`.

## shipment_items
| Column | Type | Meaning |
|---|---|---|
| shipment_id | FK → shipments (cascade) | A shipment has ≥ 1 item |
| description | string | |
| quantity | unsigned int, ≥ 1 | |
| weight_kg | decimal, nullable | |
| hs_code | string(20), nullable | Customs tariff code |

## tracking_events  *(append-only history)*
| Column | Type | Meaning |
|---|---|---|
| shipment_id | FK → shipments (cascade) | |
| event_type | string(30) | `STATUS_CHANGE, LOCATION_UPDATE, NOTE, EXCEPTION_REPORTED, EXCEPTION_RESOLVED` |
| status | string(20) | Shipment status **after** this event (so history keeps its own status) |
| location_id | FK → locations, nullable | |
| location_name | string, nullable | Free text / name of a sea area |
| latitude, longitude | decimal(10,7), nullable | Copied from the location when not typed; events without coordinates are not map points |
| description | text, nullable | |
| is_exception | boolean | Lets the timeline colour exception events differently |
| occurred_at | datetime | When it happened. Not in the future, not earlier than the latest event |
| created_by | FK → users | Who recorded it |

Index: `(shipment_id, occurred_at)`.

## shipment_exceptions
| Column | Type | Meaning |
|---|---|---|
| shipment_id | FK → shipments (cascade) | |
| type | string(30) | `CUSTOMS_HOLD, WEATHER_DELAY, PORT_CONGESTION, DAMAGED, MISROUTED, DOCUMENTATION_ISSUE` |
| severity | string(10) | `LOW, MEDIUM, HIGH` |
| status | string(20) | `OPEN → INVESTIGATING → RESOLVED` (no way back) |
| description | text | |
| resolution_notes | text, nullable | Required to resolve |
| detected_at | datetime | Detection time |
| resolved_at | datetime, nullable | Resolution time (KPI: average resolution time) |
| reported_by, resolved_by | FK → users | |

## notifications  *(Laravel database notifications)*
`id uuid`, `type`, `notifiable_type/id` (the user), `data` (JSON: title, message, shipment_id, shipment_number), `read_at`.

## audit_logs  *(append-only: only `created_at`)*
| Column | Type | Meaning |
|---|---|---|
| user_id | FK → users, nullable | **Actor** |
| action | string(60) | e.g. `shipment.created`, `tracking.added`, `exception.updated`, `user.updated` |
| entity_type, entity_id | string, bigint | Which record |
| old_values, new_values | json, nullable | Before / after (passwords and tokens are never stored) |
| ip_address | string(45) | |
| created_at | timestamp | When |

## personal_access_tokens
Created by Laravel Sanctum (`php artisan install:api`). Stores hashed API tokens.

---

## Cardinality and design decisions
* **users 1—N shipments** (as customer, as creator, as assigned operator): three separate foreign keys because they are three different roles of a person.
* **carriers 1—N shipments / locations 1—N shipments (twice: origin and destination)** — a *hasMany* because one carrier or port serves many shipments, while a shipment has exactly one of each.
* **shipments 1—N shipment_items** — cascade delete: items have no meaning without their shipment.
* **shipments 1—N tracking_events** — the history is a list that only grows. The current status is stored on `shipments.current_status` as a fast-read copy; the events are the source of truth.
* **shipments 1—N shipment_exceptions** — a shipment can have several problems over its life (e.g. weather *and* customs).
* **Restrict on delete** for users/carriers/locations used by shipments protects history; shipments themselves are **soft deleted** (and only while `CREATED`).
* **expected vs estimated arrival** are two columns: the promise never moves, the estimate does. The delay is the difference.
