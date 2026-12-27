-- SiamFilm Migration 002: New Halls (3, 4, IUltra, 4DXS), Sofa Seats & Coupon System
-- Non-destructive migration: preserves all existing rows and data.

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Expand seats.seat_type to include 'sofa' (2 combined seats)
ALTER TABLE seats
  MODIFY COLUMN seat_type ENUM('standard','vip','sofa') NOT NULL DEFAULT 'standard';

-- 2. Add admin-configurable sofa price to showtimes
ALTER TABLE showtimes
  ADD COLUMN price_sofa DECIMAL(8,2) NOT NULL DEFAULT 0.00 AFTER price_vip;

-- 3. Add coupon & discount tracking to bookings
ALTER TABLE bookings
  ADD COLUMN subtotal DECIMAL(10,2) NULL AFTER status,
  ADD COLUMN coupon_code VARCHAR(50) NULL AFTER subtotal,
  ADD COLUMN discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER coupon_code;

UPDATE bookings SET subtotal = total WHERE subtotal IS NULL;

-- 4. Create coupons table and seed initial promo codes
CREATE TABLE IF NOT EXISTS coupons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  discount_percent TINYINT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO coupons (code, discount_percent, is_active) VALUES
('WELCOME10', 10, 1),
('BANKPROMO', 25, 1)
ON DUPLICATE KEY UPDATE
  discount_percent = VALUES(discount_percent),
  is_active = VALUES(is_active);

-- 5. Add 4 new halls: 2 normal halls, 1 IUltra (IMAX parody), 1 4DXS (4DX parody)
INSERT INTO halls (id, name) VALUES
(3, 'โรงภาพยนตร์ 3'),
(4, 'โรงภาพยนตร์ 4'),
(5, 'IUltra'),
(6, '4DXS')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- 6. Seats for Hall 3 (40 seats: A-D Standard, E VIP; 8 per row)
INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 3, r.row_label, n.seat_no, r.seat_type
FROM (
  SELECT 'A' AS row_label, 'standard' AS seat_type UNION ALL
  SELECT 'B', 'standard' UNION ALL
  SELECT 'C', 'standard' UNION ALL
  SELECT 'D', 'standard' UNION ALL
  SELECT 'E', 'vip'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
  SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8
) n;

-- 7. Seats for Hall 4 (32 seats: A-C Standard, D VIP; 8 per row)
INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 4, r.row_label, n.seat_no, r.seat_type
FROM (
  SELECT 'A' AS row_label, 'standard' AS seat_type UNION ALL
  SELECT 'B', 'standard' UNION ALL
  SELECT 'C', 'standard' UNION ALL
  SELECT 'D', 'vip'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
  SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8
) n;

-- 8. Seats for Hall 5: IUltra (Large IMAX-style auditorium: 416 seat capacity)
--    Rows A-H: Standard (8 x 26 = 208 seats)
--    Rows I-O: VIP (7 x 26 = 182 seats)
--    Row P:    Sofa (13 combined 2-seat sofas = 26 seat capacity)
INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 5, r.row_label, n.seat_no, r.seat_type
FROM (
  SELECT 'A' AS row_label, 'standard' AS seat_type UNION ALL
  SELECT 'B', 'standard' UNION ALL
  SELECT 'C', 'standard' UNION ALL
  SELECT 'D', 'standard' UNION ALL
  SELECT 'E', 'standard' UNION ALL
  SELECT 'F', 'standard' UNION ALL
  SELECT 'G', 'standard' UNION ALL
  SELECT 'H', 'standard' UNION ALL
  SELECT 'I', 'vip' UNION ALL
  SELECT 'J', 'vip' UNION ALL
  SELECT 'K', 'vip' UNION ALL
  SELECT 'L', 'vip' UNION ALL
  SELECT 'M', 'vip' UNION ALL
  SELECT 'N', 'vip' UNION ALL
  SELECT 'O', 'vip'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL
  SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL
  SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14 UNION ALL SELECT 15 UNION ALL
  SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19 UNION ALL SELECT 20 UNION ALL
  SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24 UNION ALL SELECT 25 UNION ALL
  SELECT 26
) n;

INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 5, 'P', n.seat_no, 'sofa'
FROM (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL
  SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL
  SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13
) n;

-- 9. Seats for Hall 6: 4DXS (Compact motion-pod auditorium: 72 seats, 6 rows x 12 seats in 4-seat pods)
INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 6, r.row_label, n.seat_no, r.seat_type
FROM (
  SELECT 'A' AS row_label, 'standard' AS seat_type UNION ALL
  SELECT 'B', 'standard' UNION ALL
  SELECT 'C', 'standard' UNION ALL
  SELECT 'D', 'standard' UNION ALL
  SELECT 'E', 'vip' UNION ALL
  SELECT 'F', 'vip'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
  SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL
  SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12
) n;
