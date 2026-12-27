# SiamFilm API Documentation

All API endpoints are registered in `routes/api.php` and served under both Thai (`/th/api/...`) and English (`/en/api/...`) prefixes. Error messages automatically match the URL language prefix.

---

## 1. Get Live Seat Availability

Returns the current seat map for a showtime after releasing any expired 5-minute holds. Used by `public/assets/js/seat_map.js` for 2,000 ms real-time polling and pre-submit rechecks.

- **Endpoint:** `GET /{lang}/api/seats` *(also accepts `/{lang}/api/seats.php`)*
- **Authentication:** Public (no login required)
- **Query Parameters:**
  - `showtime_id` *(int, required)* — ID of the showtime.

### Success Response (`200 OK`)
```json
{
  "ok": true,
  "showtime": {
    "id": 2,
    "is_started": false,
    "price_standard": 180,
    "price_vip": 280,
    "price_sofa": 560
  },
  "rows": {
    "A": [
      {
        "id": 1,
        "row_label": "A",
        "seat_no": 1,
        "label": "A1",
        "seat_type": "standard",
        "status": "available",
        "price": 180
      }
    ]
  }
}
```
- `seat_type`: `"standard"` | `"vip"` | `"sofa"`
- `status`: `"available"` | `"held"` | `"sold"`

### Error Responses
- `400 Bad Request` — Missing or invalid `showtime_id`:
  ```json
  { "ok": false, "error": "Showtime not found." }
  ```
- `404 Not Found` — Showtime ID does not exist.
- `405 Method Not Allowed` — Non-GET request.
- `500 Internal Server Error` — Unexpected database error.

---

## 2. Verify & Use Ticket (Staff Scanner)

Atomically marks a paid, unused ticket as used (`used_at = NOW()`). Used by `public/assets/js/scanner.js` for both camera QR scans and manual code verification.

- **Endpoint:** `POST /{lang}/api/scan` *(also accepts `/{lang}/api/scan.php`)*
- **Authentication & Authorization:** Logged-in session with role `staff` or `admin`.
- **CSRF Protection:** Required via `csrf_token` form field **or** `X-CSRF-Token` request header.
- **Request Body** (`application/x-www-form-urlencoded` or `application/json`):
  - `ticket_code` *(string, required)* — 32-character hexadecimal ticket code.
  - `csrf_token` *(string, required unless sent in `X-CSRF-Token` header)*.

### Success Response — First Valid Scan (`200 OK`)
```json
{
  "ok": true,
  "state": "valid",
  "message": "Ticket verified. Entry granted.",
  "ticket": {
    "id": 12,
    "status": "paid",
    "ticket_code": "A1B2C3D4...",
    "used_at": "2026-12-27 23:10:00",
    "total": "460.00",
    "customer_name": "ลูกค้าทดสอบ",
    "starts_at": "2026-12-28 20:31:00",
    "ends_at": "2026-12-28 22:36:00",
    "movie_title": "แสงสุดท้ายแห่งสยาม (Last Light of Siam)",
    "hall_name": "โรงภาพยนตร์ 1",
    "seat_labels": "A1, G1"
  }
}
```

### Non-Valid Scan Responses (`200 OK` with `ok: false`)
- `state: "already_used"` — Ticket was previously scanned (includes `ticket` details & original `used_at`).
- `state: "not_found"` — Code does not exist.
- `state: "empty"` — Empty code submitted.
- `state: "invalid_status"` — Booking is not in `paid` status.

### Auth / Security Error Responses
- `401 Unauthorized` — Not logged in.
- `403 Forbidden` — Logged in as `customer`, OR missing/invalid CSRF token.
- `405 Method Not Allowed` — Non-POST request.
