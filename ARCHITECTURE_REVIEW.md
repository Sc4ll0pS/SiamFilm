# SiamFilm — Technical Architecture Review

**Date:** December 27, 2026  
**Scope:** Independent codebase inspection of the SiamFilm online cinema ticket booking system (`main` branch, Native PHP 8 + MySQL InnoDB + Bootstrap 5 + Vanilla JS).  
**Review Mode:** Read-only inspection and documentation. No application code, schema, or runtime behavior was modified during this review.

---

## 1. Executive Summary & Verification Scope

SiamFilm is a Native PHP 8 web application implementing online movie ticket booking, real-time seat availability polling, 5-minute transactional seat holds, checkout no-refund confirmation, server-side coupon discounts, simulated demo payment, QR e-tickets, atomic single-use staff scanning, bilingual (`/th/...`, `/en/...`) routing, and an admin management dashboard.

- **Architecture Pattern:** **Modular Monolith with MVC layering** and a lightweight constructor-based Dependency Injection (DI) container (`App\Core\Container`), without any external PHP framework.
- **Verification Basis:**
  - **Static Code Inspection:** Performed across all active PHP files (`app/`, `routes/`, `views/layouts/`, `public/router.php`, `lang/`, `tests/`), SQL files (`database/`), frontend JS/CSS (`public/assets/`), `Dockerfile`, `.htaccess`, `.gitignore`, and `docs/`.
  - **Runtime Verification:** Previously executed in this environment via PHP syntax linting (`php -l`) and `tests/run_regression.php` against local XAMPP MySQL (`8/8` regression test groups passed on commit `5332050` before the `document/` → `docs/` rename). No new runtime execution was performed during this read-only review; production Railway HTTPS deployment (**AC-18**) and physical mobile camera QR scanning remain **unverified at runtime**.

---

## 2. Architecture Overview

### 2.1 Does SiamFilm Follow MVC Principles?
**Yes, cleanly in its active codebase.**
- **Models (`app/Modules/*/Models/*Model.php`):** Encapsulate all SQL queries using constructor-injected `PDO` and prepared statements. No Model accesses `$_GET`, `$_POST`, `$_SESSION`, or HTTP headers.
- **Services (`app/Modules/*/Services/*Service.php`):** Own business validation, cross-model orchestration, and MySQL transactions (`beginTransaction`, `commit`, `rollBack`).
- **Controllers (`app/Modules/*/Controllers/*Controller.php`):** Parse `App\Core\Request`, enforce `SessionAuth` and `Csrf`, delegate to Services, and return `View::render()` or `Response::json()`.
- **Views (`app/Modules/*/Views/*.php` + `views/layouts/*.php`):** Pure HTML/PHP presentation templates escaping output with `e()`, containing zero SQL queries and zero business transactions.

### 2.2 Does SiamFilm Qualify as a Modular Monolith?
**Yes, with pragmatic lightweight boundaries.**  
The codebase is organized by 10 business domain folders under `app/Modules/` (`Auth`, `Users`, `Movies`, `Cinemas`, `Showtimes`, `Seats`, `Bookings`, `Tickets`, `Administration`, `Pages`), deployed as a single PHP/Apache process sharing one MySQL schema. Cross-module communication happens via constructor-injected Services and Models wired in `app/bootstrap.php`. However, module boundaries are enforced by convention rather than strict internal interfaces/facades (e.g., `ShowtimeService` directly injects `HallModel`, `MovieModel`, and `BookingModel` from neighboring modules).

### 2.3 Module Dependency Graph

```mermaid
flowchart TD
  Admin[Administration] --> Movies
  Admin --> Showtimes
  Admin --> Cinemas

  Auth --> Users
  Movies --> Showtimes
  Showtimes --> Cinemas
  Showtimes --> Movies
  Showtimes --> Bookings

  Seats --> Showtimes
  Seats --> Bookings

  Bookings --> Showtimes
  Bookings --> Seats
  Tickets --> Bookings

  Pages[Pages]
```

> **Architectural Observation:** There is a **bidirectional Model-level dependency** between `Movies` ↔ `Showtimes` (`MovieService` injects `ShowtimeModel`, while `ShowtimeService` injects `MovieModel`) and between `Showtimes` ↔ `Bookings` (`ShowtimeService` injects `BookingModel`, while `BookingService` injects `ShowtimeModel`) and `Seats` ↔ `Bookings` (`SeatService` injects `BookingModel`, while `BookingService` injects `SeatService`). None of these form a constructor cycle in `Container` because the cycles are broken at the Service→Model level, but they indicate tightly coupled domain data access.

### 2.4 Request Lifecycle

```mermaid
sequenceDiagram
  participant B as Browser / Fetch
  participant R as public/router.php
  participant Boot as app/bootstrap.php
  participant RT as App\Core\Router
  participant C as Module Controller
  participant S as Module Service
  participant M as Module Model
  participant DB as MySQL InnoDB (+07:00)

  B->>R: HTTP GET/POST /th/... or /en/...
  R->>R: Serve static asset or redirect / -> /th/
  R->>Boot: Load Env, Autoloader, Lang, Session, DI Container
  R->>RT: Load routes/web.php & routes/api.php
  RT->>C: Resolve Controller via Container & invoke action(Request)
  C->>C: Check SessionAuth (RBAC) & Csrf::requireValid()
  C->>S: Delegate business operation
  S->>DB: beginTransaction() (when mutating)
  S->>M: Execute prepared statement(s)
  M->>DB: SQL Query
  DB-->>M: Result / Row count
  S->>DB: commit() or rollBack()
  S-->>C: Structured result array
  C-->>B: View::render() HTML or Response::json()
```

### 2.5 Database Access Patterns & Error Handling
- **Database Access:** Single lazy-initialized `PDO` connection per PHP request via `App\Core\Database::getConnection()` (`PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`, `SET time_zone = '+07:00'`). Shared across all Models through `Container::pdo()`.
- **Error Handling Strategy:**
  - Expected domain/validation failures return structured result arrays (`['ok' => false, 'http_code' => 400|403|404|409, 'error' => '...']`) rather than throwing domain exceptions.
  - Controllers render localized error banners or call `Controller::abort(403|404, ...)` using `views/layouts/error_403.php` / `error_404.php`.
  - **Gap:** There is **no global `set_exception_handler()`** in `app/bootstrap.php` or `public/router.php`. Only selected actions (`MovieController::index`, `AuthController::login/register`, `SeatController::apiStatus`, `TicketController::apiScan`) catch `Throwable`. Uncaught database/runtime exceptions in other controllers (`BookingController`, `AdminController`, `ShowtimeController`) bubble up to PHP's default handler.

---

## 3. Actual Project Structure

```text
SiamFilm/
├── app/
│   ├── bootstrap.php                   # Timezone, Env, Autoloader, Helpers, Session, DI Container
│   ├── Core/                           # Shared MVC & security infrastructure (14 classes)
│   └── Modules/                        # 10 domain modules (Controllers, Models, Services, Views)
├── routes/
│   ├── web.php                         # Centralized HTML page routes
│   └── api.php                         # Centralized JSON API routes
├── views/layouts/                      # Shared header, footer, error_403, error_404
├── lang/
│   ├── th.php                          # Thai translations (UI, errors, Terms, FAQ)
│   └── en.php                          # English translations (UI, errors, Terms, FAQ)
├── public/
│   ├── router.php                      # Single front controller (php -S & Apache)
│   ├── .htaccess                       # Apache rewrite rules to router.php
│   ├── api/.gitkeep                    # Unused empty directory placeholder (legacy remnant)
│   └── assets/                         # CSS, vanilla JS (6 scripts), SVG posters (3)
├── database/
│   ├── schema.sql                      # Full current table definitions
│   ├── seed.sql                        # Demo accounts, movies, halls, seats, coupons, showtimes
│   ├── migration_001_agreements.sql    # Non-destructive: terms_accepted_at, checkout_agreed_at
│   ├── migration_002_halls_and_coupons.sql # Non-destructive: halls 3–6, sofa enum, price_sofa, coupons
│   └── migration_003_hall_layouts.sql  # Non-destructive: Halls 1–4 140-cap + sofa, 4DXS standard-only
├── docs/                               # ARCHITECTURE.md, API.md, DEVELOPMENT.md, + 4 course specs
├── tests/
│   └── run_regression.php              # End-to-end HTTP + DB regression suite
├── legacy/                             # Local-only archive of pre-MVC files (gitignored)
├── Dockerfile                          # php:8.2-apache container for Railway
├── .env.example                        # Environment variable template
├── .gitignore                          # Excludes .env, legacy/, vendor/, node_modules/
└── README.md                           # Setup, architecture overview, and Railway deploy guide
```

### Key File & Directory Status

| Path | Responsibility | Depended On By | Status |
|---|---|---|---|
| `public/router.php` | Front controller, static file pass-through (`cli-server`), `/` → `/th/` redirect, `/th/` & `/en/` dispatch | All HTTP traffic | **Active** |
| `public/.htaccess` | Apache mod_rewrite forwarding non-asset requests to `router.php` | Apache (Railway / XAMPP) | **Active** |
| `app/bootstrap.php` | App initialization and DI Container factory registrations | `public/router.php` | **Active** |
| `app/Core/*` (14 files) | Autoloading, DI, Routing, HTTP wrappers, DB, CSRF, RBAC, Localization, View rendering | All Modules & Layouts | **Active** |
| `routes/web.php`, `routes/api.php` | Central route table (supports clean slugs and legacy `.php` aliases) | `public/router.php` | **Active** |
| `public/assets/js/*.js` (6 files) | `seat_map.js` (2s polling + recheck), `countdown.js`, `terms_gate.js`, `scanner.js`, `admin_showtime.js`, `theme.js` | Module Views & Layouts | **Active** |
| `public/api/.gitkeep`, `public/assets/js/.gitkeep` | Empty folder placeholders from initial skeleton | None | **Unused** |
| `legacy/` | Archived pre-MVC `src/`, `views/`, `public/*.php` files | None (gitignored) | **Legacy (local only)** |
| `.env` | Local database credentials (untracked, gitignored) | `App\Core\Env` | **Active (local)** |

---

## 4. Module Analysis

### 4.1 Auth (`app/Modules/Auth/`)
- **Purpose:** User sign-in, customer registration with Terms of Service gate, and sign-out.
- **Components:** `AuthController`, `AuthService`, Views (`login.php`, `register.php`).
- **Routes:** `GET/POST /login`, `GET/POST /register`, `POST /logout` (plus `.php` aliases).
- **Tables:** `users` (via `UserModel`).
- **Dependencies:** `Users\Models\UserModel`, `Core\SessionAuth`, `Core\Csrf`, `Core\Flash`.
- **Key Logic:** `AuthService::register()` validates name/email/password (`>= 6` chars), requires `$termsAccepted === true`, checks duplicate email, hashes via `password_hash(..., PASSWORD_DEFAULT)`, and persists `terms_accepted_at = NOW()`. `AuthController::register()` enforces both `terms_accepted === '1'` and `terms_scrolled === '1'`.
- **Status:** Complete.

### 4.2 Users (`app/Modules/Users/`)
- **Purpose:** Data access encapsulation for user accounts.
- **Components:** `UserModel` (`existsByEmail`, `findByEmail`, `createCustomer`). No Controller, Service, or Views.
- **Tables:** `users`.
- **Dependencies:** `PDO`.
- **Status:** Complete (model-only domain module).

### 4.3 Movies (`app/Modules/Movies/`)
- **Purpose:** Home page movie catalog with upcoming showtimes, plus movie CRUD validation for Admin.
- **Components:** `MovieController`, `MovieService`, `MovieModel`, View (`index.php`).
- **Routes:** `GET /` (via `/th/` or `/en/`).
- **Tables:** `movies`, `showtimes` (read).
- **Dependencies:** `Showtimes\Models\ShowtimeModel`.
- **Key Logic:** `MovieService::getCatalogWithUpcomingShowtimes()` attaches only `starts_at > NOW()` showtimes. `MovieService::delete()` blocks deletion (`409`) if `showtimes` exist for the movie. `validate()` restricts `poster_url` to `http://`, `https://`, or `assets/`.
- **Status:** Complete.

### 4.4 Cinemas (`app/Modules/Cinemas/`)
- **Purpose:** Cinema hall lookup, seat tier inspection (`has_vip`, `has_sofa`), and transactional hall locking.
- **Components:** `HallModel` (`allWithTiers`, `findForUpdate`, `getSeatTiers`). No Controller, Service, or Views (halls and seats are SQL-seeded per specification).
- **Tables:** `halls`, `seats`.
- **Dependencies:** `PDO`.
- **Status:** Complete (model-only domain module).

### 4.5 Showtimes (`app/Modules/Showtimes/`)
- **Purpose:** Upcoming showtime listing grouped by date, plus transactional showtime scheduling with overlap prevention.
- **Components:** `ShowtimeController`, `ShowtimeService`, `ShowtimeModel`, View (`showtimes.php`).
- **Routes:** `GET /showtimes?movie_id=X`.
- **Tables:** `showtimes`, `movies`, `halls`, `seats`, `bookings`.
- **Dependencies:** `HallModel`, `MovieModel`, `BookingModel`.
- **Key Logic:** `ShowtimeService::save()` locks `halls` via `SELECT ... FOR UPDATE`, enforces seat-tier pricing rules (requires `price_vip > 0` only if hall has VIP; requires `price_sofa > 0` only if hall has Sofa; zeroes unused tiers for Standard-only `4DXS`), computes `ends_at = starts_at + duration_min`, checks overlaps (`starts_at < :new_end AND ends_at > :new_start`), and prevents moving halls or deleting showtimes that already have bookings.
- **Status:** Complete.

### 4.6 Seats (`app/Modules/Seats/`)
- **Purpose:** Interactive seat map rendering (Normal 140-cap, `IUltra` 416-cap with center aisle & Sofa back row, `4DXS` 72-seat 4-seat pods), live JSON availability API, and expired-hold cleanup.
- **Components:** `SeatController`, `SeatService`, `SeatModel`, View (`seats.php`).
- **Routes:** `GET /seats?showtime_id=X`, `GET /api/seats?showtime_id=X`.
- **Tables:** `seats`, `showtimes`, `booking_seats`, `bookings`.
- **Dependencies:** `ShowtimeModel`, `BookingModel`.
- **Key Logic:** `SeatService::releaseExpiredBookings()` deletes expired `booking_seats` and marks `bookings.status = 'expired'` inside a transaction before building every seat map. Blocks booking UI if `is_started` is true.
- **Status:** Complete.

### 4.7 Bookings (`app/Modules/Bookings/`)
- **Purpose:** 5-minute seat hold creation, checkout no-refund confirmation, promo coupon application (`WELCOME10`, `BANKPROMO`), and simulated demo payment.
- **Components:** `BookingController`, `BookingService`, `BookingModel`, `CouponModel`, Views (`book_error.php`, `checkout.php`, `payment.php`).
- **Routes:** `POST /book`, `GET/POST /checkout`, `GET/POST /payment`.
- **Tables:** `bookings`, `booking_seats`, `coupons`, `showtimes`, `seats`.
- **Dependencies:** `ShowtimeModel`, `SeatModel`, `SeatService`.
- **Key Logic:** Enforces 1–6 unique seats, future showtime, hall ownership of seats (BR-04), server-only pricing (BR-03), `uniq_seat` duplicate-booking conflict handling (`409`), `FOR UPDATE` row locking on coupon/agreement/payment updates, mandatory `checkout_agreed_at` before payment, and `32`-char `ticket_code` via `bin2hex(random_bytes(16))`.
- **Status:** Complete. *(Note: User-initiated booking cancellation is not implemented; unpaid holds expire automatically after 5 minutes.)*

### 4.8 Tickets (`app/Modules/Tickets/`)
- **Purpose:** Customer booking history ("My Tickets"), QR e-ticket display with strict ownership check, and Staff/Admin QR ticket scanning.
- **Components:** `TicketController`, `TicketService`, `TicketModel`, Views (`my_tickets.php`, `ticket.php`, `scan.php`).
- **Routes:** `GET /my-tickets`, `GET /ticket?id=X`, `GET /scan`, `POST /api/scan`.
- **Tables:** `bookings`, `booking_seats`, `seats`, `users`, `showtimes`, `movies`, `halls`.
- **Dependencies:** `BookingService`.
- **Key Logic:** `TicketModel::markUsedAtomically()` executes `UPDATE bookings SET used_at = NOW() WHERE ticket_code = ? AND status = 'paid' AND used_at IS NULL`; single-use entry succeeds strictly when `rowCount() === 1`.
- **Status:** Complete.

### 4.9 Administration (`app/Modules/Administration/`)
- **Purpose:** Admin dashboard orchestrating Movie CRUD and Showtime CRUD (24-hour date/hour/minute picker + dynamic VIP/Sofa disable for `4DXS`).
- **Components:** `AdminController`, View (`dashboard.php`).
- **Routes:** `GET/POST /admin` (and `admin/index.php`).
- **Tables:** Indirectly `movies`, `showtimes`, `halls`, `seats`, `bookings` via Services/Models.
- **Dependencies:** `MovieService`, `ShowtimeService`, `HallModel`.
- **Status:** Complete.

### 4.10 Pages (`app/Modules/Pages/`)
- **Purpose:** Bilingual Terms of Service and Support/FAQ pages (`mailto:contact@siamfilm.com`).
- **Components:** `PageController`, Views (`terms.php`, `support.php`).
- **Routes:** `GET /terms`, `GET /support`.
- **Tables:** None.
- **Status:** Complete.

---

## 5. Database Architecture

- **Engine & Charset:** MySQL / MariaDB with `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4` and session timezone `SET time_zone = '+07:00'`. Verified locally on XAMPP MariaDB; `Dockerfile` targets `php:8.2-apache` with `pdo_mysql` for MySQL 8 on Railway.

### 5.1 Entity-Relationship Diagram

```mermaid
erDiagram
  users ||--o{ bookings : makes
  movies ||--o{ showtimes : has
  halls ||--o{ showtimes : hosts
  halls ||--o{ seats : contains
  showtimes ||--o{ bookings : receives
  bookings ||--o{ booking_seats : includes
  seats ||--o{ booking_seats : reserved_in
  coupons }o--o{ bookings : "applied by code (soft ref)"

  users {
    int id PK
    varchar name
    varchar email UK
    varchar password_hash
    enum role
    datetime terms_accepted_at
  }
  movies {
    int id PK
    varchar title
    smallint duration_min
    varchar poster_url
  }
  halls {
    int id PK
    varchar name
  }
  seats {
    int id PK
    int hall_id FK
    char row_label
    tinyint seat_no
    enum seat_type
  }
  showtimes {
    int id PK
    int movie_id FK
    int hall_id FK
    datetime starts_at
    datetime ends_at
    decimal price_standard
    decimal price_vip
    decimal price_sofa
  }
  coupons {
    int id PK
    varchar code UK
    tinyint discount_percent
    tinyint is_active
    timestamp created_at
  }
  bookings {
    int id PK
    int user_id FK
    int showtime_id FK
    enum status
    decimal subtotal
    varchar coupon_code
    decimal discount_amount
    decimal total
    datetime expires_at
    datetime checkout_agreed_at
    datetime paid_at
    char ticket_code UK
    datetime used_at
    timestamp created_at
  }
  booking_seats {
    int booking_id PK,FK
    int showtime_id FK
    int seat_id PK,FK
    decimal price
  }
```

### 5.2 Constraints, Transactions & Data Integrity
- **Double-Booking Guarantee:** `booking_seats` defines `UNIQUE KEY uniq_seat (showtime_id, seat_id)`. Because expired `booking_seats` rows are deleted on expiration, this unique index guarantees at the storage engine level that at most one active (`pending` or `paid`) booking can hold a seat for a showtime.
- **Unique Ticket Codes:** `bookings.ticket_code CHAR(32) NULL UNIQUE`.
- **Foreign Keys:** All relational edges except `bookings.coupon_code` (soft string reference to `coupons.code`, preserving historical codes if a coupon is later deactivated) are enforced via InnoDB foreign keys with default `RESTRICT` semantics.
- **Transactions Used In:**
  1. `SeatService::releaseExpiredBookings()` — atomic `DELETE` + `UPDATE` for expired holds.
  2. `BookingService::createBooking()` — validate showtime/seats + insert `bookings` + insert `booking_seats`.
  3. `BookingService::applyCoupon()`, `confirmCheckoutAgreement()`, `processSimulatedPayment()` — lock booking row with `SELECT ... FOR UPDATE`.
  4. `ShowtimeService::save()` — lock hall row with `SELECT ... FOR UPDATE` before overlap check.

### 5.3 Identified Database & Performance Issues
1. **Missing Composite Indexes:**
   - `bookings(status, expires_at)`: `releaseExpiredBookings()` runs on **every 2-second seat poll**, scanning `bookings WHERE status = 'pending' AND expires_at <= NOW()`. Without a composite index on `(status, expires_at)`, this degrades to a full table scan as booking history grows.
   - `showtimes(hall_id, starts_at, ends_at)`: Overlap queries (`WHERE hall_id = ? AND starts_at < ? AND ends_at > ?`) and upcoming filters (`WHERE starts_at > NOW()`) rely only on the `hall_id` FK index.
2. **Seed vs. Migration 003 Drift:** `database/seed.sql` still defines Halls 1–4 with 40/32 seats and `4DXS` with VIP rows (`E`–`F`), requiring `database/migration_003_hall_layouts.sql` to be applied even after a fresh `schema.sql` + `seed.sql` import (documented in `README.md`, but easy to forget on a fresh Railway deploy).
3. **Write-on-Read Contention:** `GET /api/seats` executes a write transaction (`releaseExpiredBookings`) every 2,000 ms per open client tab. Under high concurrency, repeated `DELETE`/`UPDATE` scans on `bookings` can contend with `createBooking()` transactions.

---

## 6. Critical Workflow Analysis

### 6.1 Authentication & RBAC
- **Registration:** `GET /{lang}/register` → `AuthController::showRegister()` renders `register.php` with `#termsModal` and `terms_gate.js` (scroll-to-bottom unlocks `#termsAccepted` and sets `terms_scrolled=1`). `POST /{lang}/register` → `AuthController::register()` verifies `Csrf::requireValid()`, password match, and `terms_accepted && terms_scrolled`, calls `AuthService::register()` → `UserModel::createCustomer()` storing `password_hash()` and `terms_accepted_at = NOW()`.
- **Login:** `POST /{lang}/login` → `AuthController::login()` verifies CSRF → `AuthService::login()` fetches via `UserModel::findByEmail()`, verifies `password_verify()`, calls `SessionAuth::signIn()` (`session_regenerate_id(true)`).
- **Logout:** `POST /{lang}/logout` → `AuthController::logout()` verifies CSRF → `SessionAuth::signOut()` clears `$_SESSION`, expires session cookie, calls `session_destroy()`, then starts a fresh session for the logout flash message.
- **Authorization:** `SessionAuth::requireLogin()` redirects guests (`302`) to `/{lang}/login`; `SessionAuth::requireRole()` returns `401` (JSON) or `302` (HTML) for guests, and `403` for authenticated users lacking the required role (`admin` for `/admin`, `staff|admin` for `/scan` and `/api/scan`).

### 6.2 Movie Management
- **Listing:** `GET /{lang}/` → `MovieController::index()` → `MovieService::getCatalogWithUpcomingShowtimes()` combines `MovieModel::all()` with `ShowtimeModel::upcomingAll()`.
- **Create / Update / Delete:** `POST /{lang}/admin` (`action=add_movie|update_movie|delete_movie`) → `AdminController::handleAction()` (admin role + CSRF) → `MovieService::create/update/delete()`. Deletion is blocked (`409`) if `ShowtimeModel::countByMovie() > 0`.

### 6.3 Showtime Management
- **Create / Update:** `POST /{lang}/admin` (`action=add_showtime|update_showtime`) → `AdminController::handleAction()` builds 24-hour `YYYY-MM-DD HH:MM:00` timestamp → `ShowtimeService::create/update()` → inside transaction: `HallModel::findForUpdate()` locks hall row, `HallModel::getSeatTiers()` validates required tier prices, computes `ends_at`, `ShowtimeModel::findOverlap()` checks `starts_at < :new_end AND ends_at > :new_start` (excluding self on update), then inserts/updates and commits.
- **Delete:** `ShowtimeService::delete()` rejects (`409`) if `BookingModel::countByShowtime() > 0`.

### 6.4 Booking Workflow
1. **Seat Selection & Live Polling:** `GET /{lang}/seats?showtime_id=X` → `SeatController::show()` → `SeatService::getSeatMap()` releases expired holds and returns grouped rows. `seat_map.js` polls `GET /{lang}/api/seats` every 2,000 ms (pausing when `document.hidden`) and performs an immediate `fetch` recheck on form submit.
2. **Seat Locking (5 Minutes):** `POST /{lang}/book` → `BookingController::create()` (login + CSRF) → `BookingService::createBooking()` validates 1–6 unique seat IDs, calls `releaseExpiredBookings()`, starts transaction, verifies `is_started === false`, verifies all seats belong to the showtime's hall, calculates prices strictly from DB, inserts `bookings` (`expires_at = NOW() + 5 MIN`), inserts `booking_seats` (catching `23000`/`1062` → `rollBack()` + `409`), commits, redirects to `checkout?booking_id=X`.
3. **Checkout Agreement & Coupons:** `POST /{lang}/checkout` supports `apply_coupon`/`remove_coupon` (`BookingService::applyCoupon()` recalculates `discount_amount` and `total` under `FOR UPDATE` without extending `expires_at`) and `agree` (`BookingService::confirmCheckoutAgreement()` validates `agree_no_refund === '1'` and sets `checkout_agreed_at = NOW()`).
4. **Demo Payment:** `GET /{lang}/payment` redirects to `checkout` if `checkout_agreed_at === null`. `POST /{lang}/payment` → `BookingService::processSimulatedPayment()` locks row `FOR UPDATE`, rejects `paid`/`expired`/unagreed bookings, keeps `pending` on `outcome=fail`, and sets `status='paid'`, `paid_at=NOW()`, and 32-char `ticket_code` on `outcome=success`.
5. **Booking Cancellation:** **Not implemented.** Unpaid `pending` bookings expire automatically after 5 minutes; paid bookings are non-refundable and cannot be cancelled.

### 6.5 Ticketing & QR Validation
- **QR Generation:** `GET /{lang}/ticket?id=X` → `TicketController::show()` enforces ownership (`403` if `booking.user_id !== SessionAuth::id()`), renders `ticket.php`, and client-side `qrcodejs` encodes `booking.ticket_code`.
- **Scanning & Duplicate Prevention:** `POST /{lang}/api/scan` → `TicketController::apiScan()` (`staff|admin` + CSRF) → `TicketService::verifyAndUse()` → `TicketModel::markUsedAtomically()`. Only the first concurrent scan receives `rowCount() === 1` (`state: 'valid'`); all subsequent scans return `state: 'already_used'` with the original `used_at` timestamp.

---

## 7. Security Audit

### Summary of Security Controls Verified
- **SQL Injection:** All dynamic queries across all 8 Models use PDO prepared statements with `PDO::ATTR_EMULATE_PREPARES => false`. Dynamic `IN (...)` placeholders in `SeatModel::findInHallByIds()` are generated strictly from `count($seatIds)` after integer casting.
- **CSRF Protection:** `Csrf::requireValid()` is enforced on every state-changing `POST` action (`login`, `register`, `logout`, `book`, `checkout`, `payment`, `admin`, `api/scan`) using `hash_equals()`.
- **XSS Prevention:** View outputs consistently use `e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`), and `scanner.js` escapes dynamic values via `escapeHtml()` before `innerHTML` insertion.
- **IDOR Protection:** `BookingService::getBookingForUser()`, `applyCoupon()`, `confirmCheckoutAgreement()`, and `processSimulatedPayment()` all check `(int) $booking['user_id'] !== $userId` and return `403`.
- **File Uploads:** Not implemented (no file upload attack surface).

### Findings

| Severity | Finding | Evidence | Risk & Impact |
|---|---|---|---|
| **High** | **Missing `.dockerignore` with `COPY . /var/www/html`** | `Dockerfile` line 16; `.dockerignore` absent (`Test-Path .dockerignore === False`) | Building a Docker image locally copies `.env` (real credentials), `.git/`, and `legacy/` into the image layer. *(Confirmed by static inspection; Railway git builds exclude gitignored files, but local `docker build` does not.)* |
| **Medium** | **No Global Exception Handler / Production Error Display Guard** | `app/bootstrap.php`, `public/router.php`; `BookingController`, `AdminController`, `ShowtimeController` do not wrap DB calls in `try/catch` | If `display_errors=On` in PHP config, uncaught `PDOException`s could expose SQL structure or filesystem paths to end users. |
| **Medium** | **No Rate Limiting or Account Lockout** | `AuthController::login()`, `BookingController::handleCheckout()` (coupons), `TicketController::apiScan()` | Enables brute-force password guessing, coupon code enumeration, or ticket code probing over HTTP. |
| **Medium** | **Client-Spoofable `terms_scrolled` Hidden Field** | `AuthController::register()` checks `$_POST['terms_scrolled'] === '1'` | The server validates that `terms_accepted` was submitted and records `terms_accepted_at`, but a crafted POST can set `terms_scrolled=1` without scrolling in a browser. *(Acceptable for a web clickwrap if documented, as true scroll tracking cannot be enforced purely server-side.)* |
| **Low** | **CSRF Token Not Rotated on Login / Logout** | `SessionAuth::signIn()` regenerates session ID, but `$_SESSION['csrf_token']` is not rotated; `AuthController::logout()` calls `session_start()` immediately after `session_destroy()` | Minor session/CSRF hygiene gap; rotating `csrf_token` on privilege transitions strengthens defense-in-depth. |
| **Low** | **CDN Scripts Loaded Without Subresource Integrity (SRI)** | `views/layouts/header.php` (Bootstrap CSS), `footer.php` (Bootstrap JS), `ticket.php` (`qrcodejs`), `scan.php` (`html5-qrcode`) | If a third-party CDN is compromised, arbitrary JS/CSS could execute in user/staff browsers. |
| **Low** | **Missing HTTP Security Headers** | `public/router.php`, `public/.htaccess`, `Dockerfile` | No `Content-Security-Policy`, `X-Frame-Options`, `X-Content-Type-Options`, or `Referrer-Policy` headers are set. |
| **Informational** | **Minimal Password Policy (`>= 6` chars) & Weak Seed Passwords** | `AuthService::register()` line 34; `database/seed.sql` | Fine for a university demo, but seed accounts should be changed or removed before any public non-demo deployment. |

---

## 8. Code Quality and Architecture Review

| Dimension | Assessment & Evidence |
|---|---|
| **SOLID Principles** | **SRP** is well respected across Models, Services, and Controllers. **DIP** is partially applied: Services depend on concrete Model classes rather than interfaces, and `SessionAuth`, `Csrf`, `Flash`, `Lang`, `Database` are static utilities. |
| **Separation of Concerns** | Strong. Views are presentation-only; SQL is isolated in Models; transactions live in Services. |
| **Code Duplication** | Low overall. Minor duplication remains in `BookingService` (`applyCoupon`, `confirmCheckoutAgreement`, `processSimulatedPayment` repeat identical `findForUpdate` / ownership / paid / expired guard blocks — ~25 lines × 3) and `BookingController` (`showPayment` / `handlePayment` / `renderCheckoutView` repeat `not_found` / `forbidden` dispatch). |
| **Naming Consistency** | Consistent PSR-12 PascalCase/camelCase across `app/`. One minor legacy naming holdover: `format_thai_date()` in `app/Core/Helpers.php` actually formats both Thai BE and English CE dates (`format_date()` would be more accurate). |
| **Dependency Injection** | Clean manual constructor DI in `app/bootstrap.php` + `App\Core\Container`. Easy for a student/developer to trace without reflection magic. |
| **Global State & Coupling** | `public/router.php` sets `$GLOBALS['SIAMFILM_LANG']` and `$GLOBALS['SIAMFILM_ROUTE']`, read by `Lang::init()`, `switch_lang_url()`, and `views/layouts/header.php`. Passing `Request` or a context object would remove global coupling. |
| **Testability** | Good for HTTP integration tests (`tests/run_regression.php`), limited for isolated unit tests because `SessionAuth`, `Csrf`, `Flash`, and `Lang` are static and `Response::json()`/`redirect()` call `exit`. |
| **Scalability Limitations** | 2,000 ms polling on `GET /api/seats` executes write transactions (`releaseExpiredBookings`) per client every 2 seconds, which will create InnoDB lock contention under hundreds of concurrent users. |

---

## 9. Testing and Deployment

### 9.1 Automated Tests
- **Suite:** `tests/run_regression.php` — self-contained end-to-end HTTP + MySQL regression script that spawns a temporary `php -S 127.0.0.1:8095 -t public public/router.php` server, runs 8 test groups (root redirect, static CSS, Support/Terms TH & EN, registration Terms gate + bcrypt + bad login, RBAC 403 + CSRF 403, Admin CRUD + overlap 409 + IUltra Sofa + 4DXS Standard-only, seat maps + live API, 0/7 seat rejection + price tamper + double booking 409 + coupons + checkout agreement + demo fail/success/re-pay + ticket ownership 403 + single-use scanner, and expired hold release), and cleans up test rows.
- **How to Run:** `php tests/run_regression.php` (requires local MySQL `siamfilm` on `127.0.0.1:3306` with user `root` and empty password).
- **Coverage:** Behavioral end-to-end coverage of critical workflows is high; unit test coverage (PHPUnit) and code coverage metrics do not exist (`0%` unit-level isolation).

### 9.2 Runtime, Installation & Docker Deployment
- **Runtime Requirements:** PHP 8.2+ with `pdo_mysql`, MySQL 8 / MariaDB 10.4+ (InnoDB, `utf8mb4`), Apache with `mod_rewrite` (or PHP built-in server with `public/router.php`).
- **Environment Config:** Loaded via `App\Core\Env` from OS env vars (Railway `DB_*` or `MYSQL*` or `MYSQL_URL` / `DATABASE_URL`) with local `.env` fallback (`.env.example` committed, `.env` gitignored).
- **Docker Setup (`Dockerfile`):** `FROM php:8.2-apache`, installs `pdo_mysql`, enables `mod_rewrite`, sets `date.timezone = Asia/Bangkok`, points `DocumentRoot` to `/var/www/html/public` with `AllowOverride All`, and dynamically binds Apache to `${PORT:-80}` at container startup.
- **Deployment Assumptions:** Database schema (`schema.sql`), seed data (`seed.sql`), and `migration_003_hall_layouts.sql` must be imported manually into Railway MySQL. HTTPS is provided by Railway's edge proxy (`HTTP_X_FORWARDED_PROTO=https` is checked in `app/bootstrap.php` for `secure` session cookies).
- **CI/CD:** **Missing** (`.github/workflows/` does not exist; no automated lint or test gate on push/PR).

---

## 10. Technical Debt and Prioritized Recommendations

### Immediate Fixes (Pre-Deployment)

| # | Problem | Evidence | Impact | Suggested Solution | Priority | Complexity |
|---|---|---|---|---|---|---|
| 1 | Missing `.dockerignore` | `Dockerfile` (`COPY . /var/www/html`), no `.dockerignore` | Local Docker builds can leak `.env`, `.git/`, and `legacy/` into images | Add `.dockerignore` excluding `.env`, `.git`, `legacy/`, `tests/`, `docs/` | **High** | Low |
| 2 | Uncaught exceptions have no global handler | `app/bootstrap.php`, `BookingController`, `AdminController` | Potential stack trace / SQL leakage if `display_errors` is enabled | Register `set_exception_handler()` in `app/bootstrap.php` that logs via `error_log()` and renders a clean `500` page/JSON | **High** | Low |
| 3 | Missing composite DB indexes for polling & overlaps | `database/schema.sql` (`bookings`, `showtimes`) | Full table scans every 2s on `bookings` and on showtime overlap checks | Add migration with `INDEX idx_bookings_status_expires (status, expires_at)` and `INDEX idx_showtimes_hall_time (hall_id, starts_at, ends_at)` | **High** | Low |
| 4 | `seed.sql` lags behind `migration_003_hall_layouts.sql` | `database/seed.sql` vs `database/migration_003_hall_layouts.sql` | Fresh Railway deploy using only `schema.sql` + `seed.sql` gets old Hall 1–4 & 4DXS layouts | Sync `database/seed.sql` with the 140-cap Halls 1–4 and Standard-only `4DXS` layout | **Medium** | Low |

### Short-Term Improvements

| # | Problem | Evidence | Impact | Suggested Solution | Priority | Complexity |
|---|---|---|---|---|---|---|
| 5 | Write transaction on every 2s seat poll | `SeatController::apiStatus()` → `SeatService::releaseExpiredBookings()` | High DB write contention under concurrent traffic | Throttle cleanup (e.g., run `releaseExpiredBookings()` at most once every 5–10s or via a lightweight `EXISTS` read check before starting a write transaction) | **Medium** | Low |
| 6 | No HTTP security headers or CDN SRI | `public/router.php`, `views/layouts/header.php`, `ticket.php`, `scan.php` | Reduced browser defense-in-depth against clickjacking/MIME sniffing/CDN tampering | Emit `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy` headers and add `integrity` attributes on CDN tags | **Medium** | Low |
| 7 | `tests/run_regression.php` hardcodes local DB credentials | `tests/run_regression.php` line 34 (`root` / `''`) | Fails on environments with custom MySQL passwords or CI containers | Load `App\Core\Env` + `App\Core\Database::getConnection()` in the test runner | **Medium** | Low |
| 8 | No CI workflow | `.github/` absent | Regressions or syntax errors can be pushed undetected | Add a GitHub Actions workflow running `php -l` and `tests/run_regression.php` against a MySQL 8 service container | **Medium** | Medium |
| 9 | Duplicated pending-booking guard logic | `BookingService::applyCoupon()`, `confirmCheckoutAgreement()`, `processSimulatedPayment()` | Harder to maintain booking state transitions consistently | Extract a private `lockAndValidatePendingBooking(int $bookingId, int $userId)` helper in `BookingService` | **Low** | Low |
| 10 | Unused `.gitkeep` files & `format_thai_date()` naming | `public/api/.gitkeep`, `public/assets/js/.gitkeep`, `app/Core/Helpers.php` | Minor repo clutter and misleading helper name | Remove obsolete `.gitkeep` files and alias/rename `format_thai_date()` to `format_localized_date()` | **Low** | Low |

### Long-Term Architectural Improvements

| # | Problem | Evidence | Impact | Suggested Solution | Priority | Complexity |
|---|---|---|---|---|---|---|
| 11 | Global state (`$GLOBALS`) & static core utilities | `public/router.php`, `SessionAuth`, `Csrf`, `Lang`, `Response::exit` | Prevents fast in-memory unit testing without spawning an HTTP server | Pass `Request`/`AppContext` through `Router` and return `Response` objects from Controllers instead of calling `exit` | **Low** | High |
| 12 | Cross-module Model coupling | `ShowtimeService` directly injects `HallModel`, `MovieModel`, `BookingModel` | Tighter coupling across module boundaries | Introduce slim read-only service/facade methods per module so modules communicate via Services rather than internal Models | **Low** | Medium |
| 13 | No rate limiting on Auth / Coupons / Scan API | `AuthController`, `BookingController`, `TicketController` | Susceptible to automated credential/code stuffing in public production | Add lightweight IP/session-based rate limiting middleware in `app/Core/` | **Medium** | Medium |

---

## 11. Unverified Areas & Review Limitations

The following items **could not be verified** during this static inspection and require runtime verification in the target environment:

1. **Production Railway Deployment (AC-18):** Live container build from `Dockerfile`, Railway MySQL env var resolution (`MYSQL_URL` / `DB_*`), HTTPS cookie `secure` flag behavior behind Railway's reverse proxy, and Apache `.htaccess` rewrite behavior in the container have not been executed here.
2. **Physical Mobile Camera QR Scanning (`public/assets/js/scanner.js`):** `html5-qrcode` camera permission prompts and rear-camera decoding require a real HTTPS mobile device.
3. **High-Concurrency Stress Testing:** Concurrent multi-user race conditions (simultaneous bookings on the same seat, concurrent admin overlap writes, and 2-second polling load across dozens of tabs) were verified by code inspection of InnoDB `FOR UPDATE` / `uniq_seat` locks, not by load testing.
4. **Browser Visual Rendering:** Light/Dark mode transitions, `IUltra` 416-seat horizontal scroll ergonomics, and `4DXS` pod spacing were inspected in CSS/HTML rather than via a headless browser audit.
