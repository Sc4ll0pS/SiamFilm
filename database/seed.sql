-- SiamFilm Seed Data
-- Demo password for all seeded accounts: password

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Demo Users (bcrypt hash of "password")
INSERT INTO users (name, email, password_hash, role) VALUES
('ผู้ดูแลระบบ SiamFilm', 'admin@siamfilm.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('พนักงานตรวจตั๋ว', 'staff@siamfilm.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'staff'),
('ลูกค้าทดสอบ', 'customer@siamfilm.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'customer')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- 2. Halls (seeded via SQL; no admin UI required per specification)
INSERT INTO halls (id, name) VALUES
(1, 'โรงภาพยนตร์ 1'),
(2, 'โรงภาพยนตร์ 2')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- 3. Seats for Hall 1 (Rows A-D: Standard, Row E: VIP; 8 seats per row = 40 seats)
INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type) VALUES
(1,'A',1,'standard'),(1,'A',2,'standard'),(1,'A',3,'standard'),(1,'A',4,'standard'),(1,'A',5,'standard'),(1,'A',6,'standard'),(1,'A',7,'standard'),(1,'A',8,'standard'),
(1,'B',1,'standard'),(1,'B',2,'standard'),(1,'B',3,'standard'),(1,'B',4,'standard'),(1,'B',5,'standard'),(1,'B',6,'standard'),(1,'B',7,'standard'),(1,'B',8,'standard'),
(1,'C',1,'standard'),(1,'C',2,'standard'),(1,'C',3,'standard'),(1,'C',4,'standard'),(1,'C',5,'standard'),(1,'C',6,'standard'),(1,'C',7,'standard'),(1,'C',8,'standard'),
(1,'D',1,'standard'),(1,'D',2,'standard'),(1,'D',3,'standard'),(1,'D',4,'standard'),(1,'D',5,'standard'),(1,'D',6,'standard'),(1,'D',7,'standard'),(1,'D',8,'standard'),
(1,'E',1,'vip'),(1,'E',2,'vip'),(1,'E',3,'vip'),(1,'E',4,'vip'),(1,'E',5,'vip'),(1,'E',6,'vip'),(1,'E',7,'vip'),(1,'E',8,'vip');

-- Seats for Hall 2 (Rows A-C: Standard, Row D: VIP; 8 seats per row = 32 seats)
INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type) VALUES
(2,'A',1,'standard'),(2,'A',2,'standard'),(2,'A',3,'standard'),(2,'A',4,'standard'),(2,'A',5,'standard'),(2,'A',6,'standard'),(2,'A',7,'standard'),(2,'A',8,'standard'),
(2,'B',1,'standard'),(2,'B',2,'standard'),(2,'B',3,'standard'),(2,'B',4,'standard'),(2,'B',5,'standard'),(2,'B',6,'standard'),(2,'B',7,'standard'),(2,'B',8,'standard'),
(2,'C',1,'standard'),(2,'C',2,'standard'),(2,'C',3,'standard'),(2,'C',4,'standard'),(2,'C',5,'standard'),(2,'C',6,'standard'),(2,'C',7,'standard'),(2,'C',8,'standard'),
(2,'D',1,'vip'),(2,'D',2,'vip'),(2,'D',3,'vip'),(2,'D',4,'vip'),(2,'D',5,'vip'),(2,'D',6,'vip'),(2,'D',7,'vip'),(2,'D',8,'vip');

-- 4. Sample Movies
INSERT INTO movies (id, title, duration_min, poster_url) VALUES
(1, 'แสงสุดท้ายแห่งสยาม (Last Light of Siam)', 125, 'assets/img/poster-1.svg'),
(2, 'ปฏิบัติการข้ามขอบฟ้า (Horizon Protocol)', 110, 'assets/img/poster-2.svg'),
(3, 'คืนดาวตกที่เชียงใหม่ (Starfall in Chiang Mai)', 105, 'assets/img/poster-3.svg')
ON DUPLICATE KEY UPDATE title = VALUES(title), duration_min = VALUES(duration_min), poster_url = VALUES(poster_url);

-- 5. Sample Showtimes (relative to current time so they stay valid whenever imported)
-- Includes 1 past showtime (id=1) for testing AC-04, and upcoming showtimes (id=2..6)
INSERT INTO showtimes (id, movie_id, hall_id, starts_at, ends_at, price_standard, price_vip) VALUES
(1, 1, 1, DATE_SUB(NOW(), INTERVAL 2 HOUR), DATE_ADD(NOW(), INTERVAL 5 MINUTE), 160.00, 260.00),
(2, 1, 1, DATE_ADD(NOW(), INTERVAL 2 HOUR), DATE_ADD(NOW(), INTERVAL 245 MINUTE), 180.00, 280.00),
(3, 1, 1, DATE_ADD(NOW(), INTERVAL 1 DAY), DATE_ADD(DATE_ADD(NOW(), INTERVAL 1 DAY), INTERVAL 125 MINUTE), 180.00, 280.00),
(4, 2, 2, DATE_ADD(NOW(), INTERVAL 3 HOUR), DATE_ADD(NOW(), INTERVAL 290 MINUTE), 170.00, 270.00),
(5, 2, 2, DATE_ADD(NOW(), INTERVAL 1 DAY), DATE_ADD(DATE_ADD(NOW(), INTERVAL 1 DAY), INTERVAL 110 MINUTE), 170.00, 270.00),
(6, 3, 1, DATE_ADD(NOW(), INTERVAL 2 DAY), DATE_ADD(DATE_ADD(NOW(), INTERVAL 2 DAY), INTERVAL 105 MINUTE), 160.00, 250.00)
ON DUPLICATE KEY UPDATE starts_at = VALUES(starts_at), ends_at = VALUES(ends_at);

-- 6. Coupons
INSERT INTO coupons (code, discount_percent, is_active) VALUES
('WELCOME10', 10, 1),
('BANKPROMO', 25, 1)
ON DUPLICATE KEY UPDATE discount_percent = VALUES(discount_percent), is_active = VALUES(is_active);

-- 7. Additional Halls (3, 4, IUltra, 4DXS) & Seats
INSERT INTO halls (id, name) VALUES
(3, 'โรงภาพยนตร์ 3'),
(4, 'โรงภาพยนตร์ 4'),
(5, 'IUltra'),
(6, '4DXS')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 3, r.row_label, n.seat_no, r.seat_type
FROM (
  SELECT 'A' AS row_label, 'standard' AS seat_type UNION ALL
  SELECT 'B', 'standard' UNION ALL SELECT 'C', 'standard' UNION ALL
  SELECT 'D', 'standard' UNION ALL SELECT 'E', 'vip'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
  SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8
) n;

INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 4, r.row_label, n.seat_no, r.seat_type
FROM (
  SELECT 'A' AS row_label, 'standard' AS seat_type UNION ALL
  SELECT 'B', 'standard' UNION ALL SELECT 'C', 'standard' UNION ALL SELECT 'D', 'vip'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
  SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8
) n;

INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 5, r.row_label, n.seat_no, r.seat_type
FROM (
  SELECT 'A' AS row_label, 'standard' AS seat_type UNION ALL SELECT 'B', 'standard' UNION ALL
  SELECT 'C', 'standard' UNION ALL SELECT 'D', 'standard' UNION ALL SELECT 'E', 'standard' UNION ALL
  SELECT 'F', 'standard' UNION ALL SELECT 'G', 'standard' UNION ALL SELECT 'H', 'standard' UNION ALL
  SELECT 'I', 'vip' UNION ALL SELECT 'J', 'vip' UNION ALL SELECT 'K', 'vip' UNION ALL
  SELECT 'L', 'vip' UNION ALL SELECT 'M', 'vip' UNION ALL SELECT 'N', 'vip' UNION ALL SELECT 'O', 'vip'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL
  SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL
  SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13 UNION ALL SELECT 14 UNION ALL SELECT 15 UNION ALL
  SELECT 16 UNION ALL SELECT 17 UNION ALL SELECT 18 UNION ALL SELECT 19 UNION ALL SELECT 20 UNION ALL
  SELECT 21 UNION ALL SELECT 22 UNION ALL SELECT 23 UNION ALL SELECT 24 UNION ALL SELECT 25 UNION ALL SELECT 26
) n;

INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 5, 'P', n.seat_no, 'sofa'
FROM (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL
  SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL
  SELECT 11 UNION ALL SELECT 12 UNION ALL SELECT 13
) n;

INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT 6, r.row_label, n.seat_no, r.seat_type
FROM (
  SELECT 'A' AS row_label, 'standard' AS seat_type UNION ALL SELECT 'B', 'standard' UNION ALL
  SELECT 'C', 'standard' UNION ALL SELECT 'D', 'standard' UNION ALL SELECT 'E', 'vip' UNION ALL SELECT 'F', 'vip'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
  SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL
  SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12
) n;
