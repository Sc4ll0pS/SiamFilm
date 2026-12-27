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

    public function currentTimestamp(): string
    {
        return (string) $this->pdo->query('SELECT NOW()')->fetchColumn();
    }

    /**
     * Read-only lookup of expired (or already-expired orphaned) booking IDs holding any of the requested seats.
     *
     * @param int[] $seatIds
     * @return int[]
     */
    public function findExpiredCandidateIdsForSeats(int $showtimeId, array $seatIds, string $cutoff): array
    {
        if ($seatIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($seatIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT b.id
             FROM booking_seats bs
             JOIN bookings b ON b.id = bs.booking_id
             WHERE bs.showtime_id = ?
               AND bs.seat_id IN ({$placeholders})
               AND (
                 b.status = 'expired'
                 OR (b.status = 'pending' AND b.expires_at <= ?)
               )
             ORDER BY b.id ASC"
        );
        $stmt->execute(array_merge([$showtimeId], $seatIds, [$cutoff]));
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Read-only lookup of expired pending booking IDs and any already-expired bookings that still hold seat rows.
     *
     * @return int[]
     */
    public function findExpiredCandidateIds(string $cutoff, int $limit = 200): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id
             FROM bookings
             WHERE status = 'pending' AND expires_at <= ?
             ORDER BY id ASC
             LIMIT ?"
        );
        $stmt->bindValue(1, $cutoff);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        $pendingExpired = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        $orphanStmt = $this->pdo->prepare(
            "SELECT DISTINCT bs.booking_id
             FROM booking_seats bs
             JOIN bookings b ON b.id = bs.booking_id
             WHERE b.status = 'expired'
             ORDER BY bs.booking_id ASC
             LIMIT ?"
        );
        $orphanStmt->bindValue(1, $limit, PDO::PARAM_INT);
        $orphanStmt->execute();
        $orphanedExpired = array_map('intval', $orphanStmt->fetchAll(PDO::FETCH_COLUMN));

        $ids = array_values(array_unique(array_merge($pendingExpired, $orphanedExpired)));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    /**
     * Read-only lookup of expired pending booking IDs for a single user.
     *
     * @return int[]
     */
    public function findExpiredPendingIdsByUser(int $userId, string $cutoff): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id
             FROM bookings
             WHERE user_id = ? AND status = 'pending' AND expires_at <= ?
             ORDER BY id ASC"
        );
        $stmt->execute([$userId, $cutoff]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Lock specific candidate bookings in ascending ID order, re-verify expiration under the lock,
     * delete their booking_seats rows, and mark expired pending bookings as 'expired'.
     * Paid bookings and unexpired pending bookings are never modified.
     * Must be called inside an active transaction.
     *
     * @param int[] $bookingIds
     */
    public function releaseExpiredBookingsByIds(array $bookingIds, string $cutoff): int
    {
        $ids = array_values(array_unique(array_map('intval', $bookingIds)));
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id > 0));
        if ($ids === []) {
            return 0;
        }
        sort($ids, SORT_NUMERIC);

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $lockStmt = $this->pdo->prepare(
            "SELECT id, status, (expires_at <= ?) AS is_expired
             FROM bookings
             WHERE id IN ({$placeholders})
             ORDER BY id ASC
             FOR UPDATE"
        );
        $lockStmt->execute(array_merge([$cutoff], $ids));
        $lockedRows = $lockStmt->fetchAll();

        $toExpirePendingIds = [];
        $seatReleaseIds = [];
        foreach ($lockedRows as $row) {
            $id = (int) $row['id'];
            if ($row['status'] === 'pending' && (bool) $row['is_expired']) {
                $toExpirePendingIds[] = $id;
                $seatReleaseIds[] = $id;
            } elseif ($row['status'] === 'expired') {
                $seatReleaseIds[] = $id;
            }
        }

        if ($seatReleaseIds === []) {
            return 0;
        }

        $seatPlaceholders = implode(',', array_fill(0, count($seatReleaseIds), '?'));
        $seatRowsStmt = $this->pdo->prepare(
            "SELECT booking_id, seat_id
             FROM booking_seats
             WHERE booking_id IN ({$seatPlaceholders})
             ORDER BY booking_id ASC, seat_id ASC"
        );
        $seatRowsStmt->execute($seatReleaseIds);
        $seatRows = $seatRowsStmt->fetchAll();

        if ($seatRows !== []) {
            $deleteSeatStmt = $this->pdo->prepare(
                'DELETE FROM booking_seats WHERE booking_id = ? AND seat_id = ?'
            );
            foreach ($seatRows as $seatRow) {
                $deleteSeatStmt->execute([(int) $seatRow['booking_id'], (int) $seatRow['seat_id']]);
            }
        }

        if ($toExpirePendingIds !== []) {
            $expPlaceholders = implode(',', array_fill(0, count($toExpirePendingIds), '?'));
            $this->pdo->prepare(
                "UPDATE bookings SET status = 'expired'
                 WHERE id IN ({$expPlaceholders}) AND status = 'pending'"
            )->execute($toExpirePendingIds);
        }

        return count($seatReleaseIds);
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
                    (b.expires_at <= NOW()) AS is_expired,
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
        $stmt = $this->pdo->prepare(
            'SELECT seat_id FROM booking_seats WHERE booking_id = ? ORDER BY seat_id ASC'
        );
        $stmt->execute([$bookingId]);
        $seatIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        if ($seatIds !== []) {
            $deleteStmt = $this->pdo->prepare(
                'DELETE FROM booking_seats WHERE booking_id = ? AND seat_id = ?'
            );
            foreach ($seatIds as $seatId) {
                $deleteStmt->execute([$bookingId, $seatId]);
            }
        }

        $this->pdo->prepare("UPDATE bookings SET status = 'expired' WHERE id = ? AND status = 'pending'")
            ->execute([$bookingId]);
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
