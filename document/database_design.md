# Database Design (MySQL / InnoDB)

## 1. ER Diagram
```mermaid
erDiagram
  users ||--o{ bookings : makes
  movies ||--o{ showtimes : has
  halls ||--o{ showtimes : hosts
  halls ||--o{ seats : contains
  showtimes ||--o{ bookings : receives
  bookings ||--o{ booking_seats : includes
  seats ||--o{ booking_seats : reserved_in
```

## 2. schema.sql
```sql
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('customer','staff','admin') NOT NULL DEFAULT 'customer',
  terms_accepted_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE movies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  duration_min SMALLINT UNSIGNED NOT NULL,
  poster_url VARCHAR(500)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE halls (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE seats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  hall_id INT NOT NULL,
  row_label CHAR(2) NOT NULL,
  seat_no TINYINT UNSIGNED NOT NULL,
  seat_type ENUM('standard','vip','sofa') NOT NULL DEFAULT 'standard',
  UNIQUE (hall_id, row_label, seat_no),
  FOREIGN KEY (hall_id) REFERENCES halls(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE showtimes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  movie_id INT NOT NULL,
  hall_id INT NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  price_standard DECIMAL(8,2) NOT NULL,
  price_vip DECIMAL(8,2) NOT NULL,
  price_sofa DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  FOREIGN KEY (movie_id) REFERENCES movies(id),
  FOREIGN KEY (hall_id) REFERENCES halls(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE coupons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  discount_percent TINYINT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  showtime_id INT NOT NULL,
  status ENUM('pending','paid','expired') NOT NULL DEFAULT 'pending',
  subtotal DECIMAL(10,2) NULL,
  coupon_code VARCHAR(50) NULL,
  discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(10,2) NOT NULL,
  expires_at DATETIME NOT NULL,
  checkout_agreed_at DATETIME NULL,
  paid_at DATETIME NULL,
  ticket_code CHAR(32) NULL UNIQUE,
  used_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (showtime_id) REFERENCES showtimes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE booking_seats (
  booking_id INT NOT NULL,
  showtime_id INT NOT NULL,
  seat_id INT NOT NULL,
  price DECIMAL(8,2) NOT NULL,
  PRIMARY KEY (booking_id, seat_id),
  UNIQUE KEY uniq_seat (showtime_id, seat_id),
  FOREIGN KEY (booking_id) REFERENCES bookings(id),
  FOREIGN KEY (showtime_id) REFERENCES showtimes(id),
  FOREIGN KEY (seat_id) REFERENCES seats(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

## 3. Logic สำคัญ
ตั้งเวลาหลังเชื่อมต่อ PDO: `SET time_zone = '+07:00'` และใน PHP ใช้ `date_default_timezone_set('Asia/Bangkok')`

**ปล่อยที่นั่งหมดอายุ** (เรียกก่อนแสดงผังและก่อนจอง โดยทำใน transaction)
```sql
DELETE bs FROM booking_seats bs
JOIN bookings b ON b.id = bs.booking_id
WHERE b.status = 'pending' AND b.expires_at <= NOW();

UPDATE bookings SET status = 'expired'
WHERE status = 'pending' AND expires_at <= NOW();
```

**จองที่นั่ง**
1. ปล่อยที่นั่งหมดอายุ
2. `beginTransaction()`
3. ตรวจว่ารอบยังไม่เริ่ม และที่นั่งอยู่ในโรงของรอบนั้น
4. คำนวณราคา แล้ว insert `bookings` (`expires_at = NOW() + INTERVAL 5 MINUTE`)
5. insert `booking_seats` ทีละที่
6. `commit()` ถ้าชน `uniq_seat` หรือเกิด error ให้ `rollBack()`

**ตรวจรอบชนกัน:** ใน transaction ให้ล็อกแถว `halls` ด้วย `SELECT ... FOR UPDATE` แล้วหารอบที่ `starts_at < :new_end AND ends_at > :new_start`

**ใช้ตั๋ว:** `UPDATE bookings SET used_at = NOW() WHERE ticket_code = ? AND status = 'paid' AND used_at IS NULL` ผ่านเมื่อ `rowCount() === 1`
