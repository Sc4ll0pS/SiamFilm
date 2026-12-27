<?php

declare(strict_types=1);

namespace App\Modules\Seats\Services;

use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Seats\Models\SeatModel;
use App\Modules\Showtimes\Models\ShowtimeModel;
use PDO;
use Throwable;

/**
 * Seat map builder and expired-hold cleanup service (BR-02).
 */
final class SeatService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ShowtimeModel $showtimes,
        private readonly SeatModel $seats,
        private readonly BookingModel $bookings
    ) {
    }

    /**
     * Release expired pending bookings and free their seats inside a transaction (BR-02).
     */
    public function releaseExpiredBookings(): void
    {
        $startedTx = false;
        if (!$this->pdo->inTransaction()) {
            $this->pdo->beginTransaction();
            $startedTx = true;
        }

        try {
            $this->bookings->deleteExpiredPendingSeats();
            $this->bookings->markExpiredPendingBookings();
            if ($startedTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Build the seat map grouped by row after releasing expired holds.
     *
     * @return array{showtime: array<string, mixed>, rows: array<string, array<int, array<string, mixed>>>}|null
     */
    public function getSeatMap(int $showtimeId): ?array
    {
        $this->releaseExpiredBookings();

        $showtime = $this->showtimes->findWithDetails($showtimeId);
        if ($showtime === null) {
            return null;
        }

        $seatRows = $this->seats->findByHallWithStatus((int) $showtime['hall_id'], $showtimeId);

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
