<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Models;

use PDO;

/**
 * Persistence layer for atomic ticket verification and ticket summary lookup.
 */
final class TicketModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Atomically mark a paid, unused ticket as used (FR-12 / AC-20).
     * Returns affected row count (1 = valid first scan; 0 = invalid or already used).
     */
    public function markUsedAtomically(string $ticketCode): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE bookings
             SET used_at = NOW()
             WHERE ticket_code = ? AND status = 'paid' AND used_at IS NULL"
        );
        $stmt->execute([$ticketCode]);
        return $stmt->rowCount();
    }

    public function findSummaryByCode(string $ticketCode): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT b.id, b.status, b.ticket_code, b.used_at, b.total,
                    u.name AS customer_name,
                    s.starts_at, s.ends_at,
                    m.title AS movie_title,
                    h.name AS hall_name,
                    GROUP_CONCAT(
                        CASE WHEN se.seat_type = 'sofa' THEN CONCAT('SF', se.seat_no) ELSE CONCAT(se.row_label, se.seat_no) END
                        ORDER BY se.row_label, se.seat_no SEPARATOR ', '
                    ) AS seat_labels
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             JOIN showtimes s ON s.id = b.showtime_id
             JOIN movies m ON m.id = s.movie_id
             JOIN halls h ON h.id = s.hall_id
             LEFT JOIN booking_seats bs ON bs.booking_id = b.id
             LEFT JOIN seats se ON se.id = bs.seat_id
             WHERE b.ticket_code = ?
             GROUP BY b.id
             LIMIT 1"
        );
        $stmt->execute([$ticketCode]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
