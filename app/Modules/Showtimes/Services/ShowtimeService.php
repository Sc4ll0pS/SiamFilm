<?php

declare(strict_types=1);

namespace App\Modules\Showtimes\Services;

use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Cinemas\Models\HallModel;
use App\Modules\Movies\Models\MovieModel;
use App\Modules\Showtimes\Models\ShowtimeModel;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/**
 * Showtime scheduling business logic with transactional hall row locks and overlap checks (FR-10, FR-11).
 */
final class ShowtimeService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ShowtimeModel $showtimes,
        private readonly HallModel $halls,
        private readonly MovieModel $movies,
        private readonly BookingModel $bookings
    ) {
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function getUpcomingGroupedByDate(int $movieId): array
    {
        $rows = $this->showtimes->upcomingByMovie($movieId);
        $grouped = [];
        foreach ($rows as $row) {
            $dateKey = substr($row['starts_at'], 0, 10);
            $grouped[$dateKey][] = $row;
        }
        return $grouped;
    }

    public function find(int $showtimeId): ?array
    {
        return $this->showtimes->find($showtimeId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRecent(int $limit = 50): array
    {
        return $this->showtimes->recent($limit);
    }

    /**
     * @return array{ok: bool, http_code: int, showtime_id?: int, error?: string}
     */
    public function create(
        int $movieId,
        int $hallId,
        string $startsAtInput,
        float $priceStandard,
        float $priceVip = 0.0,
        float $priceSofa = 0.0
    ): array {
        return $this->save(null, $movieId, $hallId, $startsAtInput, $priceStandard, $priceVip, $priceSofa);
    }

    /**
     * @return array{ok: bool, http_code: int, showtime_id?: int, error?: string}
     */
    public function update(
        int $showtimeId,
        int $movieId,
        int $hallId,
        string $startsAtInput,
        float $priceStandard,
        float $priceVip = 0.0,
        float $priceSofa = 0.0
    ): array {
        if ($showtimeId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_nf')];
        }
        return $this->save($showtimeId, $movieId, $hallId, $startsAtInput, $priceStandard, $priceVip, $priceSofa);
    }

    /**
     * @return array{ok: bool, http_code: int, error?: string}
     */
    public function delete(int $showtimeId): array
    {
        if ($showtimeId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_nf')];
        }

        if ($this->bookings->countByShowtime($showtimeId) > 0) {
            return ['ok' => false, 'http_code' => 409, 'error' => t('admin.err_st_has_bk')];
        }

        if ($this->showtimes->delete($showtimeId) === 0) {
            return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_st_nf')];
        }

        return ['ok' => true, 'http_code' => 200];
    }

    /**
     * @return array{ok: bool, http_code: int, showtime_id?: int, error?: string}
     */
    private function save(
        ?int $showtimeId,
        int $movieId,
        int $hallId,
        string $startsAtInput,
        float $priceStandard,
        float $priceVip,
        float $priceSofa
    ): array {
        if ($movieId <= 0 || $hallId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_select')];
        }

        if ($priceStandard <= 0 || $priceStandard > 99999 || $priceVip < 0 || $priceVip > 99999 || $priceSofa < 0 || $priceSofa > 99999) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_price')];
        }

        $normalized = str_replace('T', ' ', trim($startsAtInput));
        if (strlen($normalized) === 16) {
            $normalized .= ':00';
        }
        $tz = new DateTimeZone('Asia/Bangkok');
        $startDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normalized, $tz);
        if (!$startDt || $startDt->format('Y-m-d H:i:s') !== $normalized) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_datetime')];
        }

        $this->pdo->beginTransaction();
        try {
            // Lock target hall row inside transaction to serialize overlap checks (FR-11)
            $hall = $this->halls->findForUpdate($hallId);
            if ($hall === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_hall_nf')];
            }

            $tiers = $this->halls->getSeatTiers($hallId);
            if ($tiers['has_vip'] && $priceVip <= 0) {
                $this->pdo->rollBack();
                return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_price')];
            }
            if (!$tiers['has_vip']) {
                $priceVip = 0.0;
            }

            if ($tiers['has_sofa'] && $priceSofa <= 0) {
                $this->pdo->rollBack();
                return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_sofa_price')];
            }
            if (!$tiers['has_sofa']) {
                $priceSofa = 0.0;
            }

            if ($showtimeId !== null) {
                $current = $this->showtimes->find($showtimeId);
                if ($current === null) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_st_nf')];
                }
                if ((int) $current['hall_id'] !== $hallId && $this->bookings->countByShowtime($showtimeId) > 0) {
                    $this->pdo->rollBack();
                    return ['ok' => false, 'http_code' => 409, 'error' => t('admin.err_st_hall_lock')];
                }
            }

            $movie = $this->movies->find($movieId);
            if ($movie === null) {
                $this->pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_movie_nf')];
            }

            $endDt = $startDt->modify('+' . (int) $movie['duration_min'] . ' minutes');
            $newStart = $startDt->format('Y-m-d H:i:s');
            $newEnd = $endDt->format('Y-m-d H:i:s');

            $conflict = $this->showtimes->findOverlap($hallId, $newStart, $newEnd, $showtimeId);
            if ($conflict !== null) {
                $this->pdo->rollBack();
                $conflictDate = format_thai_date($conflict['starts_at']);
                $conflictTime = format_time($conflict['starts_at']) . ' - ' . format_time($conflict['ends_at']);
                return [
                    'ok'        => false,
                    'http_code' => 409,
                    'error'     => t('admin.err_st_overlap', [
                        'hall'  => $hall['name'],
                        'movie' => $conflict['movie_title'],
                        'date'  => $conflictDate,
                        'time'  => $conflictTime,
                    ]),
                ];
            }

            if ($showtimeId !== null) {
                $this->showtimes->update($showtimeId, $movieId, $hallId, $newStart, $newEnd, $priceStandard, $priceVip, $priceSofa);
                $savedId = $showtimeId;
                $httpCode = 200;
            } else {
                $savedId = $this->showtimes->create($movieId, $hallId, $newStart, $newEnd, $priceStandard, $priceVip, $priceSofa);
                $httpCode = 201;
            }

            $this->pdo->commit();
            return ['ok' => true, 'http_code' => $httpCode, 'showtime_id' => $savedId];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
