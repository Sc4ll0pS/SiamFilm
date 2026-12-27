<?php

declare(strict_types=1);

/**
 * Seat availability and expired-hold cleanup logic.
 */
class SeatService
{
    /**
     * Release all expired pending bookings and free their seats (BR-02).
     */
    public static function releaseExpiredBookings(PDO $pdo): void
    {
        $startedTx = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $pdo->exec(
                "DELETE bs FROM booking_seats bs
                 JOIN bookings b ON b.id = bs.booking_id
                 WHERE b.status = 'pending' AND b.expires_at <= NOW()"
            );

            $pdo->exec(
                "UPDATE bookings SET status = 'expired'
                 WHERE status = 'pending' AND expires_at <= NOW()"
            );

            if ($startedTx) {
                $pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Build the seat map for a showtime after releasing any expired holds.
     *
     * @return array{showtime: array<string, mixed>, rows: array<string, array<int, array<string, mixed>>>}|null
     */
    public static function getSeatMap(int $showtimeId): ?array
    {
        $pdo = Database::getConnection();
        self::releaseExpiredBookings($pdo);

        $showtime = MovieRepository::findShowtime($showtimeId);
        if ($showtime === null) {
            return null;
        }

        $stmt = $pdo->prepare(
            'SELECT se.id, se.row_label, se.seat_no, se.seat_type, b.status AS booking_status
             FROM seats se
             LEFT JOIN booking_seats bs
               ON bs.seat_id = se.id AND bs.showtime_id = ?
             LEFT JOIN bookings b
               ON b.id = bs.booking_id
             WHERE se.hall_id = ?
             ORDER BY se.row_label ASC, se.seat_no ASC'
        );
        $stmt->execute([$showtimeId, $showtime['hall_id']]);
        $seatRows = $stmt->fetchAll();

        $rows = [];
        foreach ($seatRows as $seat) {
            $status = 'available';
            if ($seat['booking_status'] === 'paid') {
                $status = 'sold';
            } elseif ($seat['booking_status'] === 'pending') {
                $status = 'held';
            }

            if ($seat['seat_type'] === 'sofa') {
                $price = (float) $showtime['price_sofa'];
                $label = 'SF' . (int) $seat['seat_no'];
            } elseif ($seat['seat_type'] === 'vip') {
                $price = (float) $showtime['price_vip'];
                $label = $seat['row_label'] . $seat['seat_no'];
            } else {
                $price = (float) $showtime['price_standard'];
                $label = $seat['row_label'] . $seat['seat_no'];
            }

            $rows[$seat['row_label']][] = [
                'id'        => (int) $seat['id'],
                'row_label' => $seat['row_label'],
                'seat_no'   => (int) $seat['seat_no'],
                'label'     => $label,
                'seat_type' => $seat['seat_type'],
                'status'    => $status,
                'price'     => $price,
            ];
        }

        return [
            'showtime' => $showtime,
            'rows'     => $rows,
        ];
    }
}
