<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Services;

use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Bookings\Models\CouponModel;
use App\Modules\Seats\Models\SeatModel;
use App\Modules\Seats\Services\SeatService;
use App\Modules\Showtimes\Models\ShowtimeModel;
use PDO;
use PDOException;
use Throwable;

/**
 * Transactional booking workflow: 5-minute seat hold, server-only pricing,
 * coupon application, checkout no-refund agreement, and simulated payment.
 */
final class BookingService
{
    public const MIN_SEATS = 1;
    public const MAX_SEATS = 6;
    public const HOLD_MINUTES = 5;
    private const MAX_DEADLOCK_RETRIES = 3;

    public function __construct(
        private readonly PDO $pdo,
        private readonly BookingModel $bookings,
        private readonly ShowtimeModel $showtimes,
        private readonly SeatModel $seats,
        private readonly CouponModel $coupons,
        private readonly SeatService $seatService
    ) {
    }

    /**
     * @param array<int, mixed> $rawSeatIds
     * @return array{ok: bool, http_code: int, booking_id?: int, error?: string}
     */
    public function createBooking(int $userId, int $showtimeId, array $rawSeatIds): array
    {
        $seatIds = [];
        foreach ($rawSeatIds as $raw) {
            if (is_numeric($raw) && (int) $raw > 0) {
                $seatIds[(int) $raw] = (int) $raw;
            }
        }
        $seatIds = array_values($seatIds);
        sort($seatIds, SORT_NUMERIC);

        if (count($seatIds) < self::MIN_SEATS || count($seatIds) > self::MAX_SEATS) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('book.err_count')];
        }

        return $this->runWithDeadlockRetry(function () use ($userId, $showtimeId, $seatIds): array {
            $cutoff = $this->bookings->currentTimestamp();
            $this->pdo->beginTransaction();

            try {
                $showtime = $this->showtimes->find($showtimeId);
                if ($showtime === null) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 404, 'error' => t('book.err_not_found')];
                }

                if ((bool) $showtime['is_started']) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 400, 'error' => t('book.err_started')];
                }

                $foundSeats = $this->seats->findInHallByIds((int) $showtime['hall_id'], $seatIds);
                if (count($foundSeats) !== count($seatIds)) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 400, 'error' => t('book.err_hall_mismatch')];
                }

                // Targeted cleanup: release only expired (or orphaned expired) holds on the requested seats (BR-02)
                $expiredBookingIds = $this->bookings->findExpiredCandidateIdsForSeats($showtimeId, $seatIds, $cutoff);
                if ($expiredBookingIds !== []) {
                    $this->bookings->releaseExpiredBookingsByIds($expiredBookingIds, $cutoff);
                }

                // Calculate prices strictly on the server (BR-03)
                $priceStandard = (float) $showtime['price_standard'];
                $priceVip = (float) $showtime['price_vip'];
                $priceSofa = (float) $showtime['price_sofa'];
                $seatPriceList = [];
                $total = 0.0;

                foreach ($foundSeats as $seat) {
                    if ($seat['seat_type'] === 'sofa') {
                        $price = $priceSofa;
                    } elseif ($seat['seat_type'] === 'vip') {
                        $price = $priceVip;
                    } else {
                        $price = $priceStandard;
                    }
                    $seatPriceList[] = ['seat_id' => (int) $seat['id'], 'price' => $price];
                    $total += $price;
                }

                // Deterministic ascending seat_id insertion order prevents cross-seat deadlocks
                usort($seatPriceList, static fn (array $a, array $b): int => $a['seat_id'] <=> $b['seat_id']);

                $bookingId = $this->bookings->createPending($userId, $showtimeId, $total, $total);

                foreach ($seatPriceList as $item) {
                    $this->bookings->insertSeat($bookingId, $showtimeId, $item['seat_id'], $item['price']);
                }

                $this->pdo->commit();
                return ['ok' => true, 'http_code' => 201, 'booking_id' => $bookingId];
            } catch (PDOException $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }

                $driverCode = (int) ($e->errorInfo[1] ?? 0);
                if ($e->getCode() === '23000' || $driverCode === 1062) {
                    return ['ok' => false, 'http_code' => 409, 'error' => t('book.err_unavailable')];
                }

                throw $e;
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        });
    }

    /**
     * @return array{status: string, booking?: array<string, mixed>, seats?: array<int, array<string, mixed>>}
     */
    public function getBookingForUser(int $bookingId, int $userId): array
    {
        $booking = $this->bookings->findWithDetails($bookingId);
        if ($booking === null) {
            return ['status' => 'not_found'];
        }

        if ((int) $booking['user_id'] !== $userId) {
            return ['status' => 'forbidden'];
        }

        if ($booking['status'] === 'pending' && (bool) $booking['is_expired']) {
            $this->expireBookingIdsInTransaction([$bookingId]);
            $booking = $this->bookings->findWithDetails($bookingId) ?? $booking;
        }

        $seats = $this->bookings->findSeats($bookingId);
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
     * @return array{ok: bool, http_code: int, message?: string, error?: string}
     */
    public function applyCoupon(int $bookingId, int $userId, string $rawCode): array
    {
        $code = strtoupper(trim($rawCode));

        return $this->runWithDeadlockRetry(function () use ($bookingId, $userId, $code): array {
            $this->pdo->beginTransaction();

            try {
                $booking = $this->bookings->findForUpdate($bookingId);
                if ($booking === null) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 404, 'error' => t('payment.err_not_found')];
                }

                if ((int) $booking['user_id'] !== $userId) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 403, 'error' => t('payment.err_forbidden')];
                }

                if ($booking['status'] === 'paid') {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 409, 'error' => t('payment.err_already_paid')];
                }

                if ($booking['status'] === 'expired' || (bool) $booking['is_expired']) {
                    if ($booking['status'] === 'pending') {
                        $this->bookings->expireSingleBooking($bookingId);
                        $this->pdo->commit();
                    } else {
                        $this->pdo->rollBack();
                    }
                    return ['ok' => false, 'http_code' => 409, 'error' => t('checkout.err_expired')];
                }

                $subtotal = (float) $booking['subtotal'];

                if ($code === '') {
                    $this->bookings->updateCoupon($bookingId, $subtotal, null, 0.00, $subtotal);
                    $this->pdo->commit();
                    return ['ok' => true, 'http_code' => 200, 'message' => t('checkout.coupon_removed')];
                }

                $coupon = $this->coupons->findActiveByCode($code);
                if ($coupon === null) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 400, 'error' => t('checkout.coupon_invalid')];
                }

                $percent = (int) $coupon['discount_percent'];
                $discount = round($subtotal * ($percent / 100), 2);
                $finalTotal = max(0.0, round($subtotal - $discount, 2));

                $this->bookings->updateCoupon($bookingId, $subtotal, $coupon['code'], $discount, $finalTotal);
                $this->pdo->commit();

                return [
                    'ok'        => true,
                    'http_code' => 200,
                    'message'   => t('checkout.coupon_applied', ['code' => $coupon['code'], 'percent' => $percent]),
                ];
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        });
    }

    /**
     * @return array{ok: bool, http_code: int, error?: string}
     */
    public function confirmCheckoutAgreement(int $bookingId, int $userId, bool $agreed): array
    {
        if (!$agreed) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('checkout.err_required')];
        }

        return $this->runWithDeadlockRetry(function () use ($bookingId, $userId): array {
            $this->pdo->beginTransaction();
            try {
                $booking = $this->bookings->findForUpdate($bookingId);
                if ($booking === null) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 404, 'error' => t('payment.err_not_found')];
                }

                if ((int) $booking['user_id'] !== $userId) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 403, 'error' => t('payment.err_forbidden')];
                }

                if ($booking['status'] === 'paid') {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 409, 'error' => t('payment.err_already_paid')];
                }

                if ($booking['status'] === 'expired' || (bool) $booking['is_expired']) {
                    if ($booking['status'] === 'pending') {
                        $this->bookings->expireSingleBooking($bookingId);
                        $this->pdo->commit();
                    } else {
                        $this->pdo->rollBack();
                    }
                    return ['ok' => false, 'http_code' => 409, 'error' => t('checkout.err_expired')];
                }

                $this->bookings->markCheckoutAgreed($bookingId);
                $this->pdo->commit();
                return ['ok' => true, 'http_code' => 200];
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        });
    }

    /**
     * @return array{ok: bool, http_code: int, ticket_code?: string, retryable?: bool, error?: string}
     */
    public function processSimulatedPayment(int $bookingId, int $userId, string $outcome): array
    {
        if (!in_array($outcome, ['success', 'fail'], true)) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('payment.err_invalid')];
        }

        return $this->runWithDeadlockRetry(function () use ($bookingId, $userId, $outcome): array {
            $this->pdo->beginTransaction();
            try {
                $booking = $this->bookings->findForUpdate($bookingId);
                if ($booking === null) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 404, 'error' => t('payment.err_not_found')];
                }

                if ((int) $booking['user_id'] !== $userId) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 403, 'error' => t('payment.err_forbidden')];
                }

                if ($booking['status'] === 'paid') {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 409, 'error' => t('payment.err_already_paid')];
                }

                if ($booking['status'] === 'expired' || (bool) $booking['is_expired']) {
                    if ($booking['status'] === 'pending') {
                        $this->bookings->expireSingleBooking($bookingId);
                        $this->pdo->commit();
                    } else {
                        $this->pdo->rollBack();
                    }
                    return ['ok' => false, 'http_code' => 409, 'error' => t('payment.err_expired')];
                }

                if ($booking['checkout_agreed_at'] === null) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 400, 'error' => t('payment.err_need_agree')];
                }

                if ($outcome === 'fail') {
                    $this->pdo->commit();
                    return [
                        'ok'        => false,
                        'http_code' => 200,
                        'retryable' => true,
                        'error'     => t('payment.err_sim_fail'),
                    ];
                }

                $ticketCode = strtoupper(bin2hex(random_bytes(16)));
                $this->bookings->markPaid($bookingId, $ticketCode);
                $this->pdo->commit();

                return ['ok' => true, 'http_code' => 200, 'ticket_code' => $ticketCode];
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getUserBookings(int $userId): array
    {
        $cutoff = $this->bookings->currentTimestamp();
        $expiredIds = $this->bookings->findExpiredPendingIdsByUser($userId, $cutoff);
        if ($expiredIds !== []) {
            $this->expireBookingIdsInTransaction($expiredIds, $cutoff);
        }
        return $this->bookings->findByUser($userId);
    }

    /**
     * @param int[] $bookingIds
     */
    private function expireBookingIdsInTransaction(array $bookingIds, ?string $cutoff = null): void
    {
        $this->runWithDeadlockRetry(function () use ($bookingIds, $cutoff): void {
            $effectiveCutoff = $cutoff ?? $this->bookings->currentTimestamp();
            $this->pdo->beginTransaction();
            try {
                $this->bookings->releaseExpiredBookingsByIds($bookingIds, $effectiveCutoff);
                $this->pdo->commit();
            } catch (Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $e;
            }
        });
    }

    /**
     * Execute a transactional callback with bounded retries on recoverable InnoDB deadlocks / lock waits.
     *
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private function runWithDeadlockRetry(callable $operation): mixed
    {
        $attempt = 0;
        while (true) {
            try {
                return $operation();
            } catch (PDOException $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }

                $attempt++;
                if (!$this->isRecoverableLockError($e) || $attempt >= self::MAX_DEADLOCK_RETRIES) {
                    throw $e;
                }

                usleep(random_int(10000, 40000));
            }
        }
    }

    private function isRecoverableLockError(PDOException $e): bool
    {
        $sqlState = (string) $e->getCode();
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        return $sqlState === '40001' || $driverCode === 1213 || $driverCode === 1205;
    }
}
