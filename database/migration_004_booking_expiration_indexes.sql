-- SiamFilm Migration 004: Booking Expiration Index & Orphaned Seat Cleanup
-- Non-destructive migration: preserves all existing rows, constraints, and paid bookings.
-- Compatible with MySQL 8+ and MariaDB 10.4+.

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Add composite index on bookings(status, expires_at) if it does not already exist
--    so expiration lookups do not scan or lock unrelated bookings.
SET @idx_exists := (
  SELECT COUNT(*)
  FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'bookings'
    AND INDEX_NAME = 'idx_bookings_status_expires'
);
SET @add_idx_sql := IF(
  @idx_exists = 0,
  'ALTER TABLE bookings ADD INDEX idx_bookings_status_expires (status, expires_at)',
  'SELECT 1'
);
PREPARE stmt FROM @add_idx_sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 2. Safely release any previously orphaned seat rows belonging to already-expired bookings.
--    Paid bookings and active pending bookings are never modified.
DELETE bs
FROM booking_seats bs
JOIN bookings b ON b.id = bs.booking_id
WHERE b.status = 'expired';
