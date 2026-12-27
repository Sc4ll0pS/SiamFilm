-- SiamFilm Migration 003:
-- - Expand Halls 1, 2, 3, 4 to 140 capacity (A-F Standard x14, G-I VIP x14, J Sofa x7)
-- - Set 4DXS (Hall 6) to Standard seats only (no VIP, no Sofa)
-- Non-destructive: preserves all existing seat IDs and bookings.

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Halls 1, 2, 3, 4: Ensure rows A-F are Standard (1..14)
UPDATE seats
SET seat_type = 'standard'
WHERE hall_id IN (1, 2, 3, 4) AND row_label IN ('A','B','C','D','E','F');

INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT h.hall_id, r.row_label, n.seat_no, 'standard'
FROM (
  SELECT 1 AS hall_id UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
) h
CROSS JOIN (
  SELECT 'A' AS row_label UNION ALL SELECT 'B' UNION ALL SELECT 'C' UNION ALL
  SELECT 'D' UNION ALL SELECT 'E' UNION ALL SELECT 'F'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
  SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL
  SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL
  SELECT 13 UNION ALL SELECT 14
) n;

-- 2. Halls 1, 2, 3, 4: Add rows G-I as VIP (1..14)
INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT h.hall_id, r.row_label, n.seat_no, 'vip'
FROM (
  SELECT 1 AS hall_id UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
) h
CROSS JOIN (
  SELECT 'G' AS row_label UNION ALL SELECT 'H' UNION ALL SELECT 'I'
) r
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
  SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL
  SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12 UNION ALL
  SELECT 13 UNION ALL SELECT 14
) n;

-- 3. Halls 1, 2, 3, 4: Add last row J as Sofa (7 combined 2-seat sofas)
INSERT IGNORE INTO seats (hall_id, row_label, seat_no, seat_type)
SELECT h.hall_id, 'J', n.seat_no, 'sofa'
FROM (
  SELECT 1 AS hall_id UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
) h
CROSS JOIN (
  SELECT 1 AS seat_no UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL
  SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7
) n;

-- Backfill sofa price on existing showtimes in Halls 1-4 where price_sofa is 0
UPDATE showtimes
SET price_sofa = price_vip * 2
WHERE hall_id IN (1, 2, 3, 4) AND price_sofa = 0;

-- 4. 4DXS (Hall 6): Standard seats only (no VIP, no Sofa)
UPDATE seats
SET seat_type = 'standard'
WHERE hall_id = 6;

UPDATE showtimes
SET price_vip = 0.00, price_sofa = 0.00
WHERE hall_id = 6;
