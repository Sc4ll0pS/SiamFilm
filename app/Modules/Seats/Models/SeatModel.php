<?php

declare(strict_types=1);

namespace App\Modules\Seats\Models;

use PDO;

/**
 * Persistence layer for the seats table.
 */
final class SeatModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Fetch all seats in a hall joined with their current booking status for a given showtime.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findByHallWithStatus(int $hallId, int $showtimeId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT se.id, se.row_label, se.seat_no, se.seat_type,
                    CASE
                        WHEN b.status = 'paid' THEN 'paid'
                        WHEN b.status = 'pending' AND b.expires_at > NOW() THEN 'pending'
                        ELSE NULL
                    END AS booking_status
             FROM seats se
             LEFT JOIN booking_seats bs
               ON bs.seat_id = se.id AND bs.showtime_id = ?
             LEFT JOIN bookings b
               ON b.id = bs.booking_id
             WHERE se.hall_id = ?
             ORDER BY se.row_label ASC, se.seat_no ASC"
        );
        $stmt->execute([$showtimeId, $hallId]);
        return $stmt->fetchAll();
    }

    /**
     * Fetch specific seats belonging to a hall (enforces BR-04).
     *
     * @param int[] $seatIds
     * @return array<int, array<string, mixed>>
     */
    public function findInHallByIds(int $hallId, array $seatIds): array
    {
        if (empty($seatIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($seatIds), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT id, seat_type
             FROM seats
             WHERE hall_id = ? AND id IN ({$placeholders})
             ORDER BY id ASC"
        );
        $stmt->execute(array_merge([$hallId], $seatIds));
        return $stmt->fetchAll();
    }
}
