<?php

declare(strict_types=1);

/**
 * Admin operations: add, edit, and delete movies and showtimes
 * with transactional hall overlap protection.
 */
class AdminService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getAllMovies(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query(
            'SELECT m.id, m.title, m.duration_min, m.poster_url,
                    COUNT(s.id) AS showtime_count
             FROM movies m
             LEFT JOIN showtimes s ON s.movie_id = m.id
             GROUP BY m.id
             ORDER BY m.id DESC'
        )->fetchAll();
    }

    public static function findMovie(int $movieId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, title, duration_min, poster_url FROM movies WHERE id = ? LIMIT 1');
        $stmt->execute([$movieId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findShowtime(int $showtimeId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, movie_id, hall_id, starts_at, ends_at, price_standard, price_vip, price_sofa
             FROM showtimes
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->execute([$showtimeId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getAllHalls(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query(
            "SELECT h.id, h.name,
                    EXISTS(SELECT 1 FROM seats se WHERE se.hall_id = h.id AND se.seat_type = 'vip') AS has_vip,
                    EXISTS(SELECT 1 FROM seats se WHERE se.hall_id = h.id AND se.seat_type = 'sofa') AS has_sofa
             FROM halls h
             ORDER BY h.id ASC"
        )->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getRecentShowtimes(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query(
            'SELECT s.id, s.movie_id, s.hall_id, s.starts_at, s.ends_at,
                    s.price_standard, s.price_vip, s.price_sofa,
                    (s.starts_at <= NOW()) AS is_started,
                    m.title AS movie_title,
                    h.name AS hall_name,
                    (SELECT COUNT(*) FROM bookings b WHERE b.showtime_id = s.id) AS booking_count
             FROM showtimes s
             JOIN movies m ON m.id = s.movie_id
             JOIN halls h ON h.id = s.hall_id
             ORDER BY s.starts_at DESC
             LIMIT 50'
        )->fetchAll();
    }

    /**
     * @return array{ok: bool, title?: string, duration_min?: int, poster_url?: string, error?: string}
     */
    private static function validateMovieInput(string $title, int $durationMin, string $posterUrl): array
    {
        $title = trim($title);
        $posterUrl = trim($posterUrl);

        if ($title === '' || mb_strlen($title) > 200) {
            return ['ok' => false, 'error' => t('admin.err_movie_title')];
        }

        if ($durationMin < 1 || $durationMin > 600) {
            return ['ok' => false, 'error' => t('admin.err_duration')];
        }

        if ($posterUrl !== '') {
            if (strlen($posterUrl) > 500) {
                return ['ok' => false, 'error' => t('admin.err_poster_len')];
            }
            $isHttp = str_starts_with($posterUrl, 'http://') || str_starts_with($posterUrl, 'https://');
            $isLocalAsset = str_starts_with($posterUrl, 'assets/');
            if (!$isHttp && !$isLocalAsset) {
                return ['ok' => false, 'error' => t('admin.err_poster_scheme')];
            }
        } else {
            $posterUrl = 'assets/img/poster-1.svg';
        }

        return [
            'ok'           => true,
            'title'        => $title,
            'duration_min' => $durationMin,
            'poster_url'   => $posterUrl,
        ];
    }

    /**
     * @return array{ok: bool, movie_id?: int, error?: string}
     */
    public static function addMovie(string $title, int $durationMin, string $posterUrl): array
    {
        $v = self::validateMovieInput($title, $durationMin, $posterUrl);
        if (!$v['ok']) {
            return ['ok' => false, 'error' => $v['error']];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('INSERT INTO movies (title, duration_min, poster_url) VALUES (?, ?, ?)');
        $stmt->execute([$v['title'], $v['duration_min'], $v['poster_url']]);

        return ['ok' => true, 'movie_id' => (int) $pdo->lastInsertId()];
    }

    /**
     * @return array{ok: bool, http_code: int, error?: string}
     */
    public static function updateMovie(int $movieId, string $title, int $durationMin, string $posterUrl): array
    {
        if ($movieId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_movie_nf')];
        }

        $v = self::validateMovieInput($title, $durationMin, $posterUrl);
        if (!$v['ok']) {
            return ['ok' => false, 'http_code' => 400, 'error' => $v['error']];
        }

        $pdo = Database::getConnection();
        $check = $pdo->prepare('SELECT id FROM movies WHERE id = ? LIMIT 1');
        $check->execute([$movieId]);
        if (!$check->fetch()) {
            return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_movie_nf')];
        }

        $stmt = $pdo->prepare('UPDATE movies SET title = ?, duration_min = ?, poster_url = ? WHERE id = ?');
        $stmt->execute([$v['title'], $v['duration_min'], $v['poster_url'], $movieId]);

        return ['ok' => true, 'http_code' => 200];
    }

    /**
     * @return array{ok: bool, http_code: int, error?: string}
     */
    public static function deleteMovie(int $movieId): array
    {
        if ($movieId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_movie_nf')];
        }

        $pdo = Database::getConnection();

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM showtimes WHERE movie_id = ?');
        $countStmt->execute([$movieId]);
        if ((int) $countStmt->fetchColumn() > 0) {
            return ['ok' => false, 'http_code' => 409, 'error' => t('admin.err_movie_has_st')];
        }

        $stmt = $pdo->prepare('DELETE FROM movies WHERE id = ?');
        $stmt->execute([$movieId]);

        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_movie_nf')];
        }

        return ['ok' => true, 'http_code' => 200];
    }

    /**
     * @return array{ok: bool, http_code: int, showtime_id?: int, error?: string}
     */
    public static function addShowtime(
        int $movieId,
        int $hallId,
        string $startsAtInput,
        float $priceStandard,
        float $priceVip,
        float $priceSofa = 0.0
    ): array {
        return self::saveShowtime(null, $movieId, $hallId, $startsAtInput, $priceStandard, $priceVip, $priceSofa);
    }

    /**
     * @return array{ok: bool, http_code: int, showtime_id?: int, error?: string}
     */
    public static function updateShowtime(
        int $showtimeId,
        int $movieId,
        int $hallId,
        string $startsAtInput,
        float $priceStandard,
        float $priceVip,
        float $priceSofa = 0.0
    ): array {
        if ($showtimeId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_nf')];
        }
        return self::saveShowtime($showtimeId, $movieId, $hallId, $startsAtInput, $priceStandard, $priceVip, $priceSofa);
    }

    /**
     * @return array{ok: bool, http_code: int, showtime_id?: int, error?: string}
     */
    private static function saveShowtime(
        ?int $showtimeId,
        int $movieId,
        int $hallId,
        string $startsAtInput,
        float $priceStandard,
        float $priceVip,
        float $priceSofa = 0.0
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

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $hallStmt = $pdo->prepare('SELECT id, name FROM halls WHERE id = ? FOR UPDATE');
            $hallStmt->execute([$hallId]);
            $hall = $hallStmt->fetch();

            if (!$hall) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_hall_nf')];
            }

            // Check which seat tiers exist in this hall (e.g. 4DXS is Standard-only)
            $tierStmt = $pdo->prepare(
                "SELECT
                    SUM(seat_type = 'vip') AS vip_count,
                    SUM(seat_type = 'sofa') AS sofa_count
                 FROM seats
                 WHERE hall_id = ?"
            );
            $tierStmt->execute([$hallId]);
            $tiers = $tierStmt->fetch();
            $hallHasVip = ((int) ($tiers['vip_count'] ?? 0) > 0);
            $hallHasSofa = ((int) ($tiers['sofa_count'] ?? 0) > 0);

            if ($hallHasVip && $priceVip <= 0) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_price')];
            }
            if (!$hallHasVip) {
                $priceVip = 0.0;
            }

            if ($hallHasSofa && $priceSofa <= 0) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_sofa_price')];
            }
            if (!$hallHasSofa) {
                $priceSofa = 0.0;
            }

            if ($showtimeId !== null) {
                $curStmt = $pdo->prepare('SELECT id, hall_id FROM showtimes WHERE id = ? LIMIT 1');
                $curStmt->execute([$showtimeId]);
                $current = $curStmt->fetch();

                if (!$current) {
                    $pdo->rollBack();
                    return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_st_nf')];
                }

                if ((int) $current['hall_id'] !== $hallId) {
                    $bkStmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE showtime_id = ?');
                    $bkStmt->execute([$showtimeId]);
                    if ((int) $bkStmt->fetchColumn() > 0) {
                        $pdo->rollBack();
                        return ['ok' => false, 'http_code' => 409, 'error' => t('admin.err_st_hall_lock')];
                    }
                }
            }

            $movieStmt = $pdo->prepare('SELECT id, title, duration_min FROM movies WHERE id = ? LIMIT 1');
            $movieStmt->execute([$movieId]);
            $movie = $movieStmt->fetch();

            if (!$movie) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_movie_nf')];
            }

            $endDt = $startDt->modify('+' . (int) $movie['duration_min'] . ' minutes');
            $newStart = $startDt->format('Y-m-d H:i:s');
            $newEnd = $endDt->format('Y-m-d H:i:s');

            if ($showtimeId !== null) {
                $overlapStmt = $pdo->prepare(
                    'SELECT s.id, s.starts_at, s.ends_at, m.title AS movie_title
                     FROM showtimes s
                     JOIN movies m ON m.id = s.movie_id
                     WHERE s.hall_id = ?
                       AND s.id <> ?
                       AND s.starts_at < ?
                       AND s.ends_at > ?
                     LIMIT 1'
                );
                $overlapStmt->execute([$hallId, $showtimeId, $newEnd, $newStart]);
            } else {
                $overlapStmt = $pdo->prepare(
                    'SELECT s.id, s.starts_at, s.ends_at, m.title AS movie_title
                     FROM showtimes s
                     JOIN movies m ON m.id = s.movie_id
                     WHERE s.hall_id = ?
                       AND s.starts_at < ?
                       AND s.ends_at > ?
                     LIMIT 1'
                );
                $overlapStmt->execute([$hallId, $newEnd, $newStart]);
            }

            $conflict = $overlapStmt->fetch();
            if ($conflict) {
                $pdo->rollBack();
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
                $update = $pdo->prepare(
                    'UPDATE showtimes
                     SET movie_id = ?, hall_id = ?, starts_at = ?, ends_at = ?, price_standard = ?, price_vip = ?, price_sofa = ?
                     WHERE id = ?'
                );
                $update->execute([$movieId, $hallId, $newStart, $newEnd, $priceStandard, $priceVip, $priceSofa, $showtimeId]);
                $savedId = $showtimeId;
                $httpCode = 200;
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO showtimes (movie_id, hall_id, starts_at, ends_at, price_standard, price_vip, price_sofa)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $insert->execute([$movieId, $hallId, $newStart, $newEnd, $priceStandard, $priceVip, $priceSofa]);
                $savedId = (int) $pdo->lastInsertId();
                $httpCode = 201;
            }

            $pdo->commit();

            return ['ok' => true, 'http_code' => $httpCode, 'showtime_id' => $savedId];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, http_code: int, error?: string}
     */
    public static function deleteShowtime(int $showtimeId): array
    {
        if ($showtimeId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_st_nf')];
        }

        $pdo = Database::getConnection();

        $bkStmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE showtime_id = ?');
        $bkStmt->execute([$showtimeId]);
        if ((int) $bkStmt->fetchColumn() > 0) {
            return ['ok' => false, 'http_code' => 409, 'error' => t('admin.err_st_has_bk')];
        }

        $stmt = $pdo->prepare('DELETE FROM showtimes WHERE id = ?');
        $stmt->execute([$showtimeId]);

        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_st_nf')];
        }

        return ['ok' => true, 'http_code' => 200];
    }
}
