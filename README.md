# Karta & Co. Barbershop — Queue & Booking System (Laravel 13)

[![CI](https://github.com/mukrim0804/projectantrean/actions/workflows/ci.yml/badge.svg)](https://github.com/mukrim0804/projectantrean/actions/workflows/ci.yml)

**Live Demo:** [https://antrean.mukrim.my.id/?lang=en](https://antrean.mukrim.my.id/?lang=en)  
**Interactive API Docs:** `/docs/api` (OpenAPI 3.1 JSON at `/docs/openapi.json`) · **Health Check:** `/api/health`

A concurrency-safe **Barbershop Queue & Appointment Booking System** built with **Laravel 13**, **Blade**, and **Vanilla JS**. Designed as a zero-auth interactive portfolio sandbox that proves anti-double-booking is enforced at the **database engine level** via a Composite Unique Index (`bookings_barber_date_slot_unique`), returning structured **`HTTP 409 Conflict`** responses rather than relying on fragile client-side button locks.

---

## Core Capabilities

- **Zero-Auth Isolated Sandboxes:** Visitors receive an automatic session-scoped sandbox (`SBX-*`) pre-seeded with 3 barbers, 4 services, and realistic appointments (leaving `CHAIR 01 · Andi · 14:00` open 24/7 via operational date cutoff logic), plus 1-click **Reset Demo**.
- **Database-Enforced Anti-Double-Booking:** `INSERT`-first transactions rely on `UNIQUE (barber_id, booking_date, time_slot)` across PostgreSQL 16, MySQL 8.4, and SQLite. Duplicate or parallel writes map `SQLSTATE 23505` / `23000` into deterministic `HTTP 409 Conflict` JSON payloads.
- **Async Redis Audit Pipeline:** Confirmed bookings dispatch `RecordBookingAuditJob` via `->afterCommit()` (`$tries = 3`, `$backoff = [5, 15]`), writing structured JSON audit lines through Monolog's `JsonFormatter` (`booking_json` channel).
- **Production Readiness & Observability:** Dependency-aware `GET /api/health` (`database` + `redis` latency checks with graceful `"skipped"` mode on shared hosting), named IP `RateLimiter` guards (`HTTP 429`), cross-sandbox IDOR checks (`HTTP 422`), and interactive **OpenAPI 3.1** docs at `/docs/api`.
- **Bilingual UI (`ID` / `EN`):** Live locale switcher synchronized via session and shared cookie.

---

## Architecture & Trade-offs

Booking concurrency is enforced with an **optimistic `INSERT`-first strategy** backed by the composite unique constraint `bookings_barber_date_slot_unique` on `(barber_id, booking_date, time_slot)`. Compared to application-level mutexes or `SELECT ... FOR UPDATE` pre-checks on non-existent rows (which still suffer from gap-lock contention or phantom inserts across database engines), delegating uniqueness directly to the relational B-tree index guarantees atomic conflict resolution even when two requests arrive in the same millisecond—while keeping transactions short and portable across PostgreSQL 16, MySQL 8.4, and SQLite.

To avoid blocking HTTP booking responses with audit I/O, `RecordBookingAuditJob` is dispatched with `->afterCommit()` immediately after the booking transaction commits. In Docker and CI environments, the job runs asynchronously on a dedicated **Redis 7** queue worker (`php artisan queue:work redis`) and emits structured JSON records via Monolog's `JsonFormatter`. On constrained shared hosting (cPanel), switching `.env` to `DB_CONNECTION=mysql`, `CACHE_STORE=file`, and `QUEUE_CONNECTION=sync` executes the exact same codebase with zero PHP `fileinfo` or extra extension dependencies, and `/api/health` reports `redis.status = "skipped"` so probes stay green. The trade-off is that synchronous cPanel mode incurs minor inline log I/O on write requests, whereas Docker/VPS deployments gain full asynchronous decoupling and horizontal worker scaling.

```mermaid
sequenceDiagram
    autonumber
    participant C1 as Client A (REQ-1)
    participant C2 as Client B (REQ-2)
    participant API as Laravel BookingService
    participant DB as PostgreSQL 16 (Unique Index)
    participant Q as Redis 7 Queue & Worker

    par Parallel POST /api/booking/store (same barber, date, 14:00)
        C1->>API: POST /api/booking/store (REQ-1)
        C2->>API: POST /api/booking/store (REQ-2)
    end

    API->>DB: BEGIN + INSERT bookings (REQ-1)
    DB-->>API: Unique index PASS + COMMIT
    API->>Q: Dispatch RecordBookingAuditJob (afterCommit)
    API-->>C1: HTTP 201 CREATED (booking_code)

    API->>DB: BEGIN + INSERT bookings (REQ-2)
    DB-->>API: SQLSTATE 23505 (bookings_barber_date_slot_unique)
    API->>DB: ROLLBACK + fetch existing holder
    API-->>C2: HTTP 409 CONFLICT (SLOT_ALREADY_BOOKED)

    Q->>Q: Worker processes audit job -> JSON log (booking_json)
```

---

## Quick Start (1-Command Docker Stack)

Runs **PHP 8.3-FPM** (non-root UID `1000` with `pdo_pgsql`, `pdo_mysql`, `redis`, `opcache`), dedicated **Redis Queue Worker**, **Nginx**, **PostgreSQL 16**, and **Redis 7**:

```bash
docker compose up --build
```

- Application UI: `http://localhost:8080/?lang=en`
- Interactive API Docs (OpenAPI 3.1 / Scalar): `http://localhost:8080/docs/api`
- OpenAPI 3.1 Spec: `http://localhost:8080/docs/openapi.json`
- Health Check: `http://localhost:8080/api/health`

To include the optional **MySQL 8.4** container alongside the stack:

```bash
docker compose --profile mysql up --build
```

### Local Development (Without Docker)

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve --port=8000
```

---

## Testing & Verification

### Backend Unit & Feature Suite (PHPUnit)

```bash
php artisan test
```

### End-to-End Browser Suite (Playwright + Chromium)

Start the app server (e.g. `php artisan serve --port=8000`), then run:

```bash
cd e2e
npm install
npx playwright install chromium
BASE_URL=http://127.0.0.1:8000 npm test
```

The Playwright suite verifies:
1. End-to-end slot reservation (`HTTP 201`) and UI state lock.
2. Parallel double-booking conflict race simulation (`201 CREATED` vs `409 CONFLICT`).
3. Bilingual `ID / EN` switching plus `/api/health`, `/docs/openapi.json`, and `/docs/api` smoke checks.

---

## CI Pipeline

GitHub Actions (`.github/workflows/ci.yml`) runs three jobs on every push and pull request:
- **`backend-postgres-redis`**: PHP 8.3 + real **PostgreSQL 16** & **Redis 7** services — PHP/JS syntax checks, migrations, `EXPLAIN ANALYZE` plan verification on core slot queries, Redis cache + queue worker + JSON audit log smoke test, and full PHPUnit suite.
- **`playwright-e2e`**: Boots the app against real PostgreSQL 16 + Redis 7 and executes all Chromium E2E specs.
- **`docker-build`**: Builds the multi-stage `--target app` image and verifies non-root UID `1000`, required PHP extensions (`pdo_pgsql`, `pdo_mysql`, `redis`, `Zend OPcache`), and `php-fpm -t`.
