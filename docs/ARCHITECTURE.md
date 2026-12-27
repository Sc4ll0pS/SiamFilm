# SiamFilm Architecture (Modular Monolith + MVC)

SiamFilm is built as a **Native PHP 8 Modular Monolith** structured around business domains and **Model-View-Controller (MVC)** layers, without external full-stack frameworks.

## 1. High-Level Structure

```text
app/
├── Core/                 Shared infrastructure (Autoloader, Container, Router, Request, Response, View, Database, Csrf, SessionAuth, Lang, Flash, Env, Helpers)
├── Modules/
│   ├── Auth/             Sign in, Registration (with Terms gate), Sign out
│   ├── Users/            User persistence (UserModel)
│   ├── Movies/           Movie catalog & CRUD (MovieController, MovieService, MovieModel, Views)
│   ├── Cinemas/          Hall metadata & seat tier inspection (HallModel)
│   ├── Showtimes/        Upcoming showtimes & transactional scheduling (ShowtimeController, ShowtimeService, ShowtimeModel, Views)
│   ├── Seats/            Seat map rendering, live JSON API, expired-hold cleanup (SeatController, SeatService, SeatModel, Views)
│   ├── Bookings/         5-min seat hold, coupons, checkout agreement, demo payment (BookingController, BookingService, BookingModel, CouponModel, Views)
│   ├── Tickets/          My Tickets, QR E-Ticket view, Staff QR scanner (TicketController, TicketService, TicketModel, Views)
│   ├── Administration/   Admin dashboard orchestrating MovieService, ShowtimeService, HallModel
│   └── Pages/            Informational policy & support pages (Terms of Service, Support/FAQ)
└── bootstrap.php         Environment, timezone (+07:00), autoloader, session, and DI container wiring
routes/
├── web.php               Centralized web route registrations
└── api.php               Centralized JSON API route registrations
views/
└── layouts/              Shared HTML shell (header.php, footer.php, error_403.php, error_404.php)
public/
├── router.php            Single front controller (PHP built-in server & Apache .htaccess)
├── .htaccess             Apache URL rewrite rules
└── assets/               CSS, vanilla JS, SVG posters
```

## 2. MVC Responsibilities

| Layer | Responsibility | Rules |
|---|---|---|
| **Router (`app/Core/Router.php`)** | Maps HTTP method + localized route slug (`/th/...`, `/en/...`) to `[Controller::class, 'method']`. | Supports clean slugs and legacy `.php` paths. |
| **Controllers (`Modules/*/Controllers`)** | Parse `Request`, enforce `SessionAuth` / `Csrf`, delegate business work to Services, return `View::render()` or `Response::json()`. | Zero SQL queries; no direct transaction management. |
| **Services (`Modules/*/Services`)** | Own business rules, validation, and MySQL transactions (`beginTransaction` / `commit` / `rollBack`). | Coordinate multiple Models via constructor injection. |
| **Models (`Modules/*/Models`)** | Encapsulate all SQL queries using injected `PDO` and prepared statements. | No HTTP/session awareness; return plain arrays/scalars. |
| **Views (`Modules/*/Views` + `views/layouts/`)** | Presentation HTML only; escape every output with `e()`. | No database queries or business logic. |

## 3. Request Lifecycle

```mermaid
flowchart LR
  Client["Browser / Fetch"] --> Front["public/router.php"]
  Front --> Boot["app/bootstrap.php (DI Container + Session + Lang)"]
  Boot --> Router["App\\Core\\Router (routes/web.php & api.php)"]
  Router --> Ctrl["Module Controller (Auth / CSRF / Request)"]
  Ctrl --> Svc["Module Service (Business Rules + Transactions)"]
  Svc --> Model["Module Model (PDO Prepared Statements)"]
  Model --> DB[("MySQL InnoDB (+07:00)")]
  Ctrl --> View["App\\Core\\View / JSON Response"]
  View --> Client
```

## 4. Module Boundaries & Dependencies

- **Auth** depends on `Users\Models\UserModel` and `Core\SessionAuth`.
- **Movies** depends on `MovieModel` and `Showtimes\Models\ShowtimeModel` (to attach upcoming showtimes to the catalog and block deleting movies that still have showtimes).
- **Showtimes** depends on `ShowtimeModel`, `Cinemas\Models\HallModel` (for `SELECT ... FOR UPDATE` hall locks and seat-tier checks), `Movies\Models\MovieModel`, and `Bookings\Models\BookingModel` (to block deleting or moving halls of booked showtimes).
- **Seats** depends on `ShowtimeModel`, `SeatModel`, and `BookingModel` (to release expired holds before building the seat map).
- **Bookings** depends on `BookingModel`, `CouponModel`, `ShowtimeModel`, `SeatModel`, and `Seats\Services\SeatService`.
- **Tickets** depends on `TicketModel` (atomic single-use `UPDATE`) and `Bookings\Services\BookingService` (for My Tickets & strict ownership verification).
- **Administration** is a thin orchestration controller delegating to `MovieService`, `ShowtimeService`, and `HallModel`.

## 5. Database Access & Concurrency Patterns

- **Timezone Consistency:** PHP runs `date_default_timezone_set('Asia/Bangkok')` and `Database::getConnection()` executes `SET time_zone = '+07:00'`.
- **Seat Hold Expiration (BR-02):** `SeatService::releaseExpiredBookings()` deletes expired `booking_seats` and marks `bookings.status = 'expired'` inside a transaction before displaying seat maps, booking seats, or listing user bookings.
- **Double-Booking Prevention (BR-01):** `BookingService::createBooking()` inserts `bookings` and `booking_seats` inside a transaction backed by `UNIQUE KEY uniq_seat (showtime_id, seat_id)`; SQLSTATE `23000` / MySQL `1062` rolls back cleanly and returns HTTP `409`.
- **Showtime Overlap Prevention (FR-11):** `ShowtimeService` locks the target hall via `SELECT id, name FROM halls WHERE id = ? FOR UPDATE` inside a transaction before checking `starts_at < :new_end AND ends_at > :new_start`.
- **Atomic Single-Use Tickets (FR-12):** `TicketModel::markUsedAtomically()` executes `UPDATE bookings SET used_at = NOW() WHERE ticket_code = ? AND status = 'paid' AND used_at IS NULL`; entry is granted strictly when `rowCount() === 1`.
