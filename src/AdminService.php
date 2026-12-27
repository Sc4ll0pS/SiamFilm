<?php

declare(strict_types=1);

/**
 * Admin operations: add movies and add showtimes with hall overlap protection.
 * Implements FR-10 (Must) and FR-11 (Should).
 */
class AdminService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getAllMovies(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query('SELECT id, title, duration_min, poster_url FROM movies ORDER BY id DESC')->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getAllHalls(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query('SELECT id, name FROM halls ORDER BY id ASC')->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getRecentShowtimes(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query(
            'SELECT s.id, s.movie_id, s.hall_id, s.starts_at, s.ends_at,
                    s.price_standard, s.price_vip,
                    (s.starts_at <= NOW()) AS is_started,
                    m.title AS movie_title,
                    h.name AS hall_name
             FROM showtimes s
             JOIN movies m ON m.id = s.movie_id
             JOIN halls h ON h.id = s.hall_id
             ORDER BY s.starts_at DESC
             LIMIT 50'
        )->fetchAll();
    }

    /**
     * Add a new movie (FR-10).
     *
     * @return array{ok: bool, movie_id?: int, error?: string}
     */
    public static function addMovie(string $title, int $durationMin, string $posterUrl): array
    {
        $title = trim($title);
        $posterUrl = trim($posterUrl);

        if ($title === '' || mb_strlen($title) > 200) {
            return ['ok' => false, 'error' => 'กรุณากรอกชื่อภาพยนตร์ (ไม่เกิน 200 ตัวอักษร)'];
        }

        if ($durationMin < 1 || $durationMin > 600) {
            return ['ok' => false, 'error' => 'ความยาวภาพยนตร์ต้องอยู่ระหว่าง 1 ถึง 600 นาที'];
        }

        if ($posterUrl !== '') {
            if (strlen($posterUrl) > 500) {
                return ['ok' => false, 'error' => 'ลิงก์โปสเตอร์ยาวเกิน 500 ตัวอักษร'];
            }
            $isHttp = str_starts_with($posterUrl, 'http://') || str_starts_with($posterUrl, 'https://');
            $isLocalAsset = str_starts_with($posterUrl, 'assets/');
            if (!$isHttp && !$isLocalAsset) {
                return ['ok' => false, 'error' => 'ลิงก์โปสเตอร์ต้องขึ้นต้นด้วย https://, http:// หรือ assets/'];
            }
        } else {
            $posterUrl = 'assets/img/poster-1.svg';
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('INSERT INTO movies (title, duration_min, poster_url) VALUES (?, ?, ?)');
        $stmt->execute([$title, $durationMin, $posterUrl]);

        return ['ok' => true, 'movie_id' => (int) $pdo->lastInsertId()];
    }

    /**
     * Add a new showtime with transactional hall lock & overlap check (FR-10 + FR-11).
     *
     * @return array{ok: bool, http_code: int, showtime_id?: int, error?: string}
     */
    public static function addShowtime(
        int $movieId,
        int $hallId,
        string $startsAtInput,
        float $priceStandard,
        float $priceVip
    ): array {
        if ($movieId <= 0 || $hallId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => 'กรุณาเลือกภาพยนตร์และโรงภาพยนตร์'];
        }

        if ($priceStandard <= 0 || $priceVip <= 0 || $priceStandard > 99999 || $priceVip > 99999) {
            return ['ok' => false, 'http_code' => 400, 'error' => 'กรุณาระบุราคาที่นั่ง Standard และ VIP ให้ถูกต้อง'];
        }

        // Parse HTML5 datetime-local ("YYYY-MM-DDTHH:MM") or "YYYY-MM-DD HH:MM:SS"
        $normalized = str_replace('T', ' ', trim($startsAtInput));
        if (strlen($normalized) === 16) {
            $normalized .= ':00';
        }
        $tz = new DateTimeZone('Asia/Bangkok');
        $startDt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $normalized, $tz);
        if (!$startDt || $startDt->format('Y-m-d H:i:s') !== $normalized) {
            return ['ok' => false, 'http_code' => 400, 'error' => 'รูปแบบวันและเวลาเริ่มฉายไม่ถูกต้อง'];
        }

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            // Lock the hall row inside the transaction to prevent concurrent overlap races (FR-11)
            $hallStmt = $pdo->prepare('SELECT id, name FROM halls WHERE id = ? FOR UPDATE');
            $hallStmt->execute([$hallId]);
            $hall = $hallStmt->fetch();

            if (!$hall) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => 'ไม่พบโรงภาพยนตร์ที่เลือก'];
            }

            $movieStmt = $pdo->prepare('SELECT id, title, duration_min FROM movies WHERE id = ? LIMIT 1');
            $movieStmt->execute([$movieId]);
            $movie = $movieStmt->fetch();

            if (!$movie) {
                $pdo->rollBack();
                return ['ok' => false, 'http_code' => 404, 'error' => 'ไม่พบภาพยนตร์ที่เลือก'];
            }

            $endDt = $startDt->modify('+' . (int) $movie['duration_min'] . ' minutes');
            $newStart = $startDt->format('Y-m-d H:i:s');
            $newEnd = $endDt->format('Y-m-d H:i:s');

            // Overlap check: starts_at < :new_end AND ends_at > :new_start (FR-11 / AC-19)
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
            $conflict = $overlapStmt->fetch();

            if ($conflict) {
                $pdo->rollBack();
                $conflictDate = format_thai_date($conflict['starts_at']);
                $conflictTime = format_time($conflict['starts_at']) . ' - ' . format_time($conflict['ends_at']);
                return [
                    'ok'        => false,
                    'http_code' => 409,
                    'error'     => "รอบฉายเวลาชนกันใน {$hall['name']} (ชนกับเรื่อง \"{$conflict['movie_title']}\" วันที่ {$conflictDate} เวลา {$conflictTime} น.)",
                ];
            }

            $insert = $pdo->prepare(
                'INSERT INTO showtimes (movie_id, hall_id, starts_at, ends_at, price_standard, price_vip)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $insert->execute([$movieId, $hallId, $newStart, $newEnd, $priceStandard, $priceVip]);
            $showtimeId = (int) $pdo->lastInsertId();

            $pdo->commit();

            return [
                'ok'          => true,
                'http_code'   => 201,
                'showtime_id' => $showtimeId,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
