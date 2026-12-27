<?php

declare(strict_types=1);

/**
 * Core booking, 5-minute seat hold, checkout no-refund agreement,
 * simulated payment, and ticket lookup logic.
 */
class BookingService
{
    public const MIN_SEATS = 1;
    public const MAX_SEATS = 6;
    public const HOLD_MINUTES = 5;

    /**
     * Create a pending booking and hold 1-6 seats for 5 minutes inside a transaction.
     *
     * @param array<int, mixed> $rawSeatIds
     * @return array{ok: bool, http_code: int, booking_id?: int, error?: string}
     */
    public static function createBooking(int $userId, int $showtimeId, array $rawSeatIds): array
    {
        $seatIds = [];
        foreach ($rawSeatIds as $raw) {
            if (is_numeric($raw) && (int) $raw > 0) {
                $seatIds[(int) $raw] = (int) $raw;
            }
        }
        $seatIds = array_values($seatIds);

        if (count($seatIds) < self::MIN_SEATS || count($seatIds) > self::MAX_SEATS) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('book.err_count')];
        }

        $pdo = Database::getConnection();
        SeatService::releaseExpiredBookings($pdo);

        $pdo->beginTransaction();
        try {
            $stStmt = $pdo->prepare(
                'SELECT id, hall_id, price_standard, price_vip, price_sofa, (starts_at <= NOW()) AS is_started
                 FROM showtimes
                 WHERE id = ?
                 LIMIT 1'
            );
            $stStmt->execute([$showtimeId]);
            $showtime = $stStmt->fetch();

            if (!$showtime) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => t('book.err_not_found')];
            }

            if ((bool) $showtime['is_started']) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 400, 'error' => t('book.err_started')];
            }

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
                return ['ok' => false, 'http_code' => 400, 'error' => t('book.err_hall_mismatch')];
            }

            $priceStandard = (float) $showtime['price_standard'];
            $priceVip = (float) $showtime['price_vip'];
            $priceSofa = (float) $showtime['price_sofa'];
            $seatPriceList = [];
            $total = 0.0;

            foreach ($seats as $seat) {
                if ($seat['seat_type'] === 'sofa') {
                    $price = $priceSofa;
                } elseif ($seat['seat_type'] === 'vip') {
                    $price = $priceVip;
                } else {
                    $price = $priceStandard;
                }
                $seatPriceList[] = [
                    'seat_id' => (int) $seat['id'],
                    'price'   => $price,
                ];
                $total += $price;
            }

            $insertBooking = $pdo->prepare(
                "INSERT INTO bookings (user_id, showtime_id, status, subtotal, discount_amount, total, expires_at)
                 VALUES (?, ?, 'pending', ?, 0.00, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))"
            );
            $insertBooking->execute([$userId, $showtimeId, $total, $total]);
            $bookingId = (int) $pdo->lastInsertId();

            $insertSeat = $pdo->prepare(
                'INSERT INTO booking_seats (booking_id, showtime_id, seat_id, price)
                 VALUES (?, ?, ?, ?)'
            );
            foreach ($seatPriceList as $item) {
                $insertSeat->execute([$bookingId, $showtimeId, $item['seat_id'], $item['price']]);
            }

            $pdo->commit();

            return ['ok' => true, 'http_code' => 201, 'booking_id' => $bookingId];
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $driverCode = (int) ($e->errorInfo[1] ?? 0);
            if ($e->getCode() === '23000' || $driverCode === 1062) {
                return ['ok' => false, 'http_code' => 409, 'error' => t('book.err_unavailable')];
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
            'SELECT b.id, b.user_id, b.showtime_id, b.status,
                    COALESCE(b.subtotal, b.total) AS subtotal,
                    b.coupon_code, b.discount_amount, b.total,
                    b.expires_at, b.checkout_agreed_at, b.paid_at, b.ticket_code, b.used_at, b.created_at,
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
     * Apply or remove a coupon on a pending booking (server-side discount calculation - BR-03).
     * Does NOT extend the 5-minute seat hold timer.
     *
     * @return array{ok: bool, http_code: int, message?: string, error?: string}
     */
    public static function applyCoupon(int $bookingId, int $userId, string $rawCode): array
    {
        $code = strtoupper(trim($rawCode));
        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, user_id, status, COALESCE(subtotal, total) AS subtotal, (expires_at <= NOW()) AS is_expired
                 FROM bookings
                 WHERE id = ?
                 FOR UPDATE'
            );
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch();

            if (!$booking) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => t('payment.err_not_found')];
            }

            if ((int) $booking['user_id'] !== $userId) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 403, 'error' => t('payment.err_forbidden')];
            }

            if ($booking['status'] === 'paid') {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 409, 'error' => t('payment.err_already_paid')];
            }

            if ($booking['status'] === 'expired' || (bool) $booking['is_expired']) {
                if ($booking['status'] === 'pending') {
                    $pdo->prepare('DELETE FROM booking_seats WHERE booking_id = ?')->execute([$bookingId]);
                    $pdo->prepare("UPDATE bookings SET status = 'expired' WHERE id = ?")->execute([$bookingId]);
                    $pdo->commit();
                } else {
                    $pdo->rollBack();
                }
                return ['ok' => false, 'http_code' => 409, 'error' => t('checkout.err_expired')];
            }

            $subtotal = (float) $booking['subtotal'];

            if ($code === '') {
                $upd = $pdo->prepare(
                    "UPDATE bookings SET subtotal = ?, coupon_code = NULL, discount_amount = 0.00, total = ? WHERE id = ? AND status = 'pending'"
                );
                $upd->execute([$subtotal, $subtotal, $bookingId]);
                $pdo->commit();
                return ['ok' => true, 'http_code' => 200, 'message' => t('checkout.coupon_removed')];
            }

            $cStmt = $pdo->prepare(
                'SELECT code, discount_percent FROM coupons WHERE code = ? AND is_active = 1 LIMIT 1'
            );
            $cStmt->execute([$code]);
            $coupon = $cStmt->fetch();

            if (!$coupon) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 400, 'error' => t('checkout.coupon_invalid')];
            }

            $percent = (int) $coupon['discount_percent'];
            $discount = round($subtotal * ($percent / 100), 2);
            $finalTotal = max(0.0, round($subtotal - $discount, 2));

            $upd = $pdo->prepare(
                "UPDATE bookings
                 SET subtotal = ?, coupon_code = ?, discount_amount = ?, total = ?
                 WHERE id = ? AND status = 'pending'"
            );
            $upd->execute([$subtotal, $coupon['code'], $discount, $finalTotal, $bookingId]);
            $pdo->commit();

            return [
                'ok'        => true,
                'http_code' => 200,
                'message'   => t('checkout.coupon_applied', ['code' => $coupon['code'], 'percent' => $percent]),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Validate and record checkout agreement before payment (FR-14 / AC-22).
     * Does NOT extend the 5-minute hold timer.
     *
     * @return array{ok: bool, http_code: int, error?: string}
     */
    public static function confirmCheckoutAgreement(int $bookingId, int $userId, bool $agreed): array
    {
        if (!$agreed) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('checkout.err_required')];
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
                return ['ok' => false, 'http_code' => 404, 'error' => t('payment.err_not_found')];
            }

            if ((int) $booking['user_id'] !== $userId) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 403, 'error' => t('payment.err_forbidden')];
            }

            if ($booking['status'] === 'paid') {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 409, 'error' => t('payment.err_already_paid')];
            }

            if ($booking['status'] === 'expired' || (bool) $booking['is_expired']) {
                if ($booking['status'] === 'pending') {
                    $pdo->prepare('DELETE FROM booking_seats WHERE booking_id = ?')->execute([$bookingId]);
                    $pdo->prepare("UPDATE bookings SET status = 'expired' WHERE id = ?")->execute([$bookingId]);
                    $pdo->commit();
                } else {
                    $pdo->rollBack();
                }
                return ['ok' => false, 'http_code' => 409, 'error' => t('checkout.err_expired')];
            }

            $upd = $pdo->prepare('UPDATE bookings SET checkout_agreed_at = NOW() WHERE id = ? AND status = \'pending\'');
            $upd->execute([$bookingId]);
            $pdo->commit();

            return ['ok' => true, 'http_code' => 200];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Process simulated payment (Demo): outcome = 'success' or 'fail'.
     * Requires checkout_agreed_at IS NOT NULL (FR-14).
     *
     * @return array{ok: bool, http_code: int, ticket_code?: string, retryable?: bool, error?: string}
     */
    public static function processSimulatedPayment(int $bookingId, int $userId, string $outcome): array
    {
        if (!in_array($outcome, ['success', 'fail'], true)) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('payment.err_invalid')];
        }

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, user_id, status, checkout_agreed_at, (expires_at <= NOW()) AS is_expired
                 FROM bookings
                 WHERE id = ?
                 FOR UPDATE'
            );
            $stmt->execute([$bookingId]);
            $booking = $stmt->fetch();

            if (!$booking) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => t('payment.err_not_found')];
            }

            if ((int) $booking['user_id'] !== $userId) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 403, 'error' => t('payment.err_forbidden')];
            }

            if ($booking['status'] === 'paid') {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 409, 'error' => t('payment.err_already_paid')];
            }

            if ($booking['status'] === 'expired' || (bool) $booking['is_expired']) {
                if ($booking['status'] === 'pending') {
                    $pdo->prepare('DELETE FROM booking_seats WHERE booking_id = ?')->execute([$bookingId]);
                    $pdo->prepare("UPDATE bookings SET status = 'expired' WHERE id = ?")->execute([$bookingId]);
                    $pdo->commit();
                } else {
                    $pdo->rollBack();
                }

                return ['ok' => false, 'http_code' => 409, 'error' => t('payment.err_expired')];
            }

            if ($booking['checkout_agreed_at'] === null) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 400, 'error' => t('payment.err_need_agree')];
            }

            if ($outcome === 'fail') {
                $pdo->commit();
                return [
                    'ok'        => false,
                    'http_code' => 200,
                    'retryable' => true,
                    'error'     => t('payment.err_sim_fail'),
                ];
            }

            $ticketCode = strtoupper(bin2hex(random_bytes(16)));
            $update = $pdo->prepare(
                "UPDATE bookings
                 SET status = 'paid', paid_at = NOW(), ticket_code = ?
                 WHERE id = ? AND status = 'pending'"
            );
            $update->execute([$ticketCode, $bookingId]);
            $pdo->commit();

            return ['ok' => true, 'http_code' => 200, 'ticket_code' => $ticketCode];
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
            "SELECT b.id, b.showtime_id, b.status, b.total, b.expires_at, b.checkout_agreed_at,
                    b.paid_at, b.ticket_code, b.used_at, b.created_at,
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
