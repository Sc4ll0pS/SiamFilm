<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Models;

use PDO;

/**
 * Persistence layer for bookings and booking_seats tables.
 */
final class BookingModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function deleteExpiredPendingSeats(): void
    {
        $this->pdo->exec(
            "DELETE bs FROM booking_seats bs
             JOIN bookings b ON b.id = bs.booking_id
             WHERE b.status = 'pending' AND b.expires_at <= NOW()"
        );
    }

    public function markExpiredPendingBookings(): void
    {
        $this->pdo->exec(
            "UPDATE bookings SET status = 'expired'
             WHERE status = 'pending' AND expires_at <= NOW()"
        );
    }

    public function createPending(int $userId, int $showtimeId, float $subtotal, float $total): int
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO bookings (user_id, showtime_id, status, subtotal, discount_amount, total, expires_at)
             VALUES (?, ?, 'pending', ?, 0.00, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))"
        );
        $stmt->execute([$userId, $showtimeId, $subtotal, $total]);
        return (int) $this->pdo->lastInsertId();
    }

    public function insertSeat(int $bookingId, int $showtimeId, int $seatId, float $price): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO booking_seats (booking_id, showtime_id, seat_id, price)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$bookingId, $showtimeId, $seatId, $price]);
    }

    public function findWithDetails(int $bookingId): ?array
    {
        $stmt = $this->pdo->prepare(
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
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findSeats(int $bookingId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT se.row_label, se.seat_no, se.seat_type, bs.price
             FROM booking_seats bs
             JOIN seats se ON se.id = bs.seat_id
             WHERE bs.booking_id = ?
             ORDER BY se.row_label ASC, se.seat_no ASC'
        );
        $stmt->execute([$bookingId]);
        return $stmt->fetchAll();
    }

    public function findForUpdate(int $bookingId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, user_id, status, COALESCE(subtotal, total) AS subtotal,
                    checkout_agreed_at, (expires_at <= NOW()) AS is_expired
             FROM bookings
             WHERE id = ?
             FOR UPDATE'
        );
        $stmt->execute([$bookingId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function expireSingleBooking(int $bookingId): void
    {
        $this->pdo->prepare('DELETE FROM booking_seats WHERE booking_id = ?')->execute([$bookingId]);
        $this->pdo->prepare("UPDATE bookings SET status = 'expired' WHERE id = ?")->execute([$bookingId]);
    }

    public function updateCoupon(
        int $bookingId,
        float $subtotal,
        ?string $couponCode,
        float $discountAmount,
        float $finalTotal
    ): void {
        $stmt = $this->pdo->prepare(
            "UPDATE bookings
             SET subtotal = ?, coupon_code = ?, discount_amount = ?, total = ?
             WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$subtotal, $couponCode, $discountAmount, $finalTotal, $bookingId]);
    }

    public function markCheckoutAgreed(int $bookingId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE bookings SET checkout_agreed_at = NOW() WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$bookingId]);
    }

    public function markPaid(int $bookingId, string $ticketCode): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE bookings
             SET status = 'paid', paid_at = NOW(), ticket_code = ?
             WHERE id = ? AND status = 'pending'"
        );
        $stmt->execute([$ticketCode, $bookingId]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findByUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT b.id, b.showtime_id, b.status, b.total, b.expires_at, b.checkout_agreed_at,
                    b.paid_at, b.ticket_code, b.used_at, b.created_at,
                    s.starts_at, s.ends_at,
                    m.title AS movie_title,
                    h.name AS hall_name,
                    GROUP_CONCAT(
                        CASE WHEN se.seat_type = 'sofa' THEN CONCAT('SF', se.seat_no) ELSE CONCAT(se.row_label, se.seat_no) END
                        ORDER BY se.row_label, se.seat_no SEPARATOR ', '
                    ) AS seat_labels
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

    public function countByShowtime(int $showtimeId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM bookings WHERE showtime_id = ?');
        $stmt->execute([$showtimeId]);
        return (int) $stmt->fetchColumn();
    }
}
