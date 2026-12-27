-- SiamFilm Migration 001: Add Terms of Service & Checkout Agreement timestamps
-- Non-destructive migration: preserves all existing rows and data.

SET NAMES utf8mb4;
SET time_zone = '+07:00';

ALTER TABLE users
  ADD COLUMN terms_accepted_at DATETIME NULL AFTER role;

ALTER TABLE bookings
  ADD COLUMN checkout_agreed_at DATETIME NULL AFTER expires_at;
