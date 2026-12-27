<?php

declare(strict_types=1);

/**
 * Core booking, 5-minute seat hold, simulated payment, and ticket lookup logic.
 * Enforces BR-01, BR-02, BR-03, BR-04, BR-05, FR-05..FR-09.
 */
class BookingService
{
    public const MIN_SEATS = 1;
    public const MAX_SEATS = 6;
    public const HOLD_MINUTES = 5;

    /**
     * Create a pending booking and hold 1-6 seats for 5 minutes inside a transaction.
     * Prices are calculated strictly on the server from DB values (BR-03).
     *
     * @param array<int, mixed> $rawSeatIds
     * @return array{ok: bool, http_code: int, booking_id?: int, error?: string}
     */
    public static function createBooking(int $userId, int $showtimeId, array $rawSeatIds): array
    {
        // Validate and deduplicate seat IDs (FR-05 / AC-06)
        $seatIds = [];
        foreach ($rawSeatIds as $raw) {
            if (is_numeric($raw) && (int) $raw > 0) {
                $seatIds[(int) $raw] = (int) $raw;
            }
        }
        $seatIds = array_values($seatIds);

        if (count($seatIds) < self::MIN_SEATS || count($seatIds) > self::MAX_SEATS) {
            return [
                'ok'        => false,
                'http_code' => 400,
                'error'     => 'กรุณาเลือกที่นั่งตั้งแต่ 1 ถึง 6 ที่นั่งต่อการจอง',
            ];
        }

        $pdo = Database::getConnection();

        // Step 1: Release expired pending bookings before holding new seats (BR-02)
        SeatService::releaseExpiredBookings($pdo);

        // Step 2: Transaction to validate showtime, seats, calculate total, and insert
        $pdo->beginTransaction();
        try {
            // Step 3: Check showtime exists and has not started (BR-05)
            $stStmt = $pdo->prepare(
                'SELECT id, hall_id, price_standard, price_vip, (starts_at <= NOW()) AS is_started
                 FROM showtimes
                 WHERE id = ?
                 LIMIT 1'
            );
            $stStmt->execute([$showtimeId]);
            $showtime = $stStmt->fetch();

            if (!$showtime) {
                $pdo->rollBack();
                return [
                    'ok'        => false,
                    'http_code' => 404,
                    'error'     => 'ไม่พบรอบฉายที่เลือก',
                ];
            }

            if ((bool) $showtime['is_started']) {
                $pdo->rollBack();
                return [
                    'ok'        => false,
                    'http_code' => 400,
                    'error'     => 'รอบฉายนี้เริ่มฉายแล้ว ไม่สามารถจองได้',
                ];
            }

            // Step 3b: Verify all selected seats belong to this showtime's hall (BR-04)
            $placeholders = implode(',', array_fill(0, count($seatIds), '?'));
            $seatStmt = $pdo->prepare(
                "SELECT id, seat_type
                 FROM seats
                 WHERE hall_id = ? AND id IN ({$placeholders})"
            );
            $seatStmt->execute(array_merge([(int) $showtime['hall_id']], $seatIds));
            $seats = $seatStmt->fetchAll();

            if (count($seats) !== count($seatIds)) {
                $pdo->rollBack();
                return [
                    'ok'        => false,
                    'http_code' => 400,
                    'error'     => 'ที่นั่งที่เลือกไม่ถูกต้องหรือไม่ได้อยู่ในโรงภาพยนตร์ของรอบฉายนี้',
                ];
            }

            // Step 4: Calculate prices strictly on the server (BR-03)
            $priceStandard = (float) $showtime['price_standard'];
            $priceVip = (float) $showtime['price_vip'];
            $seatPriceList = [];
            $total = 0.0;

            foreach ($seats as $seat) {
                $price = $seat['seat_type'] === 'vip' ? $priceVip : $priceStandard;
                $seatPriceList[] = [
                    'seat_id' => (int) $seat['id'],
                    'price'   => $price,
                ];
                $total += $price;
            }

            $insertBooking = $pdo->prepare(
                "INSERT INTO bookings (user_id, showtime_id, status, total, expires_at)
                 VALUES (?, ?, 'pending', ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))"
            );
            $insertBooking->execute([$userId, $showtimeId, $total]);
            $bookingId = (int) $pdo->lastInsertId();

            // Step 5: Insert booking_seats one by one (UNIQUE KEY uniq_seat prevents double booking - BR-01)
            $insertSeat = $pdo->prepare(
                'INSERT INTO booking_seats (booking_id, showtime_id, seat_id, price)
                 VALUES (?, ?, ?, ?)'
            );
            foreach ($seatPriceList as $item) {
                $insertSeat->execute([$bookingId, $showtimeId, $item['seat_id'], $item['price']]);
            }

            $pdo->commit();

            return [
                'ok'         => true,
                'http_code'  => 201,
                'booking_id' => $bookingId,
            ];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // SQLSTATE 23000 / MySQL 1062 = Duplicate entry on uniq_seat (AC-07)
            $driverCode = (int) ($e->errorInfo[1] ?? 0);
            if ($e->getCode() === '23000' || $driverCode === 1062) {
                return [
                    'ok'        => false,
                    'http_code' => 409,
                    'error'     => 'ที่นั่งไม่ว่าง มีผู้จองที่นั่งบางรายการไปแล้ว กรุณาเลือกที่นั่งใหม่',
                ];
            }

            throw $e;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Fetch a booking with strict ownership check (FR-09 / AC-14).
     *
     * @return array{status: string, booking?: array<string, mixed>, seats?: array<int, array<string, mixed>>}
     */
    public static function getBookingForUser(int $bookingId, int $userId): array
    {
        $pdo = Database::getConnection();
        SeatService::releaseExpiredBookings($pdo);

        $stmt = $pdo->prepare(
            'SELECT b.id, b.user_id, b.showtime_id, b.status, b.total,
                    b.expires_at, b.paid_at, b.ticket_code, b.used_at, b.created_at,
                    GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), b.expires_at)) AS remaining_seconds,
                    s.starts_at, s.ends_at,
                    m.title AS movie_title, m.duration_min, m.poster_url,
                    h.name AS hall_name
             FROM bookings b
             JOIN showtimes s ON s.id = b.showtime_id
             JOIN movies m ON m.id = s.movie_id
             JOIN halls h ON h.id = s.hall_id
             WHERE b.id = ?
             LIMIT 1'
        );
        $stmt->execute([$bookingId]);
        $booking = $stmt->fetch();

        if (!$booking) {
            return ['status' => 'not_found'];
        }

        if ((int) $booking['user_id'] !== $userId) {
            return ['status' => 'forbidden'];
        }

        $seatStmt = $pdo->prepare(
            'SELECT se.row_label, se.seat_no, se.seat_type, bs.price
             FROM booking_seats bs
             JOIN seats se ON se.id = bs.seat_id
             WHERE bs.booking_id = ?
             ORDER BY se.row_label ASC, se.seat_no ASC'
        );
        $seatStmt->execute([$bookingId]);
        $seats = $seatStmt->fetchAll();

        $booking['id'] = (int) $booking['id'];
        $booking['user_id'] = (int) $booking['user_id'];
        $booking['showtime_id'] = (int) $booking['showtime_id'];
        $booking['remaining_seconds'] = (int) $booking['remaining_seconds'];

        return [
            'status'  => 'ok',
            'booking' => $booking,
            'seats'   => $seats,
        ];
    }

    /**
     * Process simulated payment (Demo): outcome = 'success' or 'fail' (FR-07 / AC-09..AC-11).
     *
     * @return array{ok: bool, http_code: int, ticket_code?: string, retryable?: bool, error?: string}
     */
    public static function processSimulatedPayment(int $bookingId, int $userId, string $outcome): array
    {
        if (!in_array($outcome, ['success', 'fail'], true)) {
            return [
                'ok'        => false,
                'http_code' => 400,
                'error'     => 'คำสั่งชำระเงินจำลองไม่ถูกต้อง',
            ];
        }

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, user_id, status, (expires_at <= NOW()) AS is_expired
                 FROM bookings
                 WHERE id = ?
                 FOR UPDATE'
            );
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch();

            if (!$booking) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => 'ไม่พบรายการจอง'];
            }

            if ((int) $booking['user_id'] !== $userId) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 403, 'error' => 'คุณไม่มีสิทธิ์ทำรายการนี้'];
            }

            // AC-11: Already paid -> reject
            if ($booking['status'] === 'paid') {
                $pdo->rollBack();
                return [
                    'ok'        => false,
                    'http_code' => 409,
                    'error'     => 'รายการจองนี้ชำระเงินเรียบร้อยแล้ว ไม่สามารถชำระซ้ำได้',
                ];
            }

            // AC-11: Already expired or past expires_at -> mark expired, release seats, reject
            if ($booking['status'] === 'expired' || (bool) $booking['is_expired']) {
                if ($booking['status'] === 'pending') {
                    $pdo->prepare('DELETE FROM booking_seats WHERE booking_id = ?')->execute([$bookingId]);
                    $pdo->prepare("UPDATE bookings SET status = 'expired' WHERE id = ?")->execute([$bookingId]);
                    $pdo->commit();
                } else {
                    $pdo->rollBack();
                }

                return [
                    'ok'        => false,
                    'http_code' => 409,
                    'error'     => 'รายการจองนี้หมดเวลาแล้ว ที่นั่งถูกปล่อยกลับคืน กรุณาเลือกที่นั่งใหม่',
                ];
            }

            // AC-10: Simulated failure keeps status = 'pending' so user can retry
            if ($outcome === 'fail') {
                $pdo->commit();
                return [
                    'ok'        => false,
                    'http_code' => 200,
                    'retryable' => true,
                    'error'     => 'จำลองการชำระเงินไม่สำเร็จ รายการจองยังอยู่ในสถานะรอชำระ คุณสามารถลองชำระใหม่ได้ก่อนหมดเวลา',
                ];
            }

            // AC-09 & AC-13: Simulated success -> mark paid + generate unique 32-char ticket_code
            $ticketCode = strtoupper(bin2hex(random_bytes(16)));
            $update = $pdo->prepare(
                "UPDATE bookings
                 SET status = 'paid', paid_at = NOW(), ticket_code = ?
                 WHERE id = ? AND status = 'pending'"
            );
            $update->execute([$ticketCode, $bookingId]);
            $pdo->commit();

            return [
                'ok'          => true,
                'http_code'   => 200,
                'ticket_code' => $ticketCode,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Fetch booking history for the logged-in user (FR-09).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getUserBookings(int $userId): array
    {
        $pdo = Database::getConnection();
        SeatService::releaseExpiredBookings($pdo);

        $stmt = $pdo->prepare(
            "SELECT b.id, b.showtime_id, b.status, b.total, b.expires_at, b.paid_at,
                    b.ticket_code, b.used_at, b.created_at,
                    s.starts_at, s.ends_at,
                    m.title AS movie_title,
                    h.name AS hall_name,
                    GROUP_CONCAT(CONCAT(se.row_label, se.seat_no) ORDER BY se.row_label, se.seat_no SEPARATOR ', ') AS seat_labels
             FROM bookings b
             JOIN showtimes s ON s.id = b.showtime_id
             JOIN movies m ON m.id = s.movie_id
             JOIN halls h ON h.id = s.hall_id
             LEFT JOIN booking_seats bs ON bs.booking_id = b.id
             LEFT JOIN seats se ON se.id = bs.seat_id
             WHERE b.user_id = ?
             GROUP BY b.id
             ORDER BY b.created_at DESC, b.id DESC"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }
}
