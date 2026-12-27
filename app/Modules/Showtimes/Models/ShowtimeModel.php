<?php

declare(strict_types=1);

namespace App\Modules\Showtimes\Models;

use PDO;

/**
 * Persistence layer for the showtimes table.
 */
final class ShowtimeModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingAll(): array
    {
        return $this->pdo->query(
            'SELECT s.id, s.movie_id, s.hall_id, s.starts_at, s.ends_at,
                    s.price_standard, s.price_vip, s.price_sofa, h.name AS hall_name
             FROM showtimes s
             JOIN halls h ON h.id = s.hall_id
             WHERE s.starts_at > NOW()
             ORDER BY s.starts_at ASC'
        )->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function upcomingByMovie(int $movieId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.id, s.movie_id, s.hall_id, s.starts_at, s.ends_at,
                    s.price_standard, s.price_vip, s.price_sofa, h.name AS hall_name,
                    EXISTS(SELECT 1 FROM seats se WHERE se.hall_id = s.hall_id AND se.seat_type = 'vip') AS has_vip,
                    EXISTS(SELECT 1 FROM seats se WHERE se.hall_id = s.hall_id AND se.seat_type = 'sofa') AS has_sofa
             FROM showtimes s
             JOIN halls h ON h.id = s.hall_id
             WHERE s.movie_id = ? AND s.starts_at > NOW()
             ORDER BY s.starts_at ASC"
        );
        $stmt->execute([$movieId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['has_vip'] = (bool) $row['has_vip'];
            $row['has_sofa'] = (bool) $row['has_sofa'];
        }
        unset($row);
        return $rows;
    }

    public function findWithDetails(int $showtimeId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT s.id, s.movie_id, s.hall_id, s.starts_at, s.ends_at,
                    s.price_standard, s.price_vip, s.price_sofa,
                    (s.starts_at <= NOW()) AS is_started,
                    EXISTS(SELECT 1 FROM seats se WHERE se.hall_id = s.hall_id AND se.seat_type = 'vip') AS has_vip,
                    EXISTS(SELECT 1 FROM seats se WHERE se.hall_id = s.hall_id AND se.seat_type = 'sofa') AS has_sofa,
                    m.title AS movie_title, m.duration_min, m.poster_url,
                    h.name AS hall_name
             FROM showtimes s
             JOIN movies m ON m.id = s.movie_id
             JOIN halls h ON h.id = s.hall_id
             WHERE s.id = ?
             LIMIT 1"
        );
        $stmt->execute([$showtimeId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['movie_id'] = (int) $row['movie_id'];
        $row['hall_id'] = (int) $row['hall_id'];
        $row['is_started'] = (bool) $row['is_started'];
        $row['has_vip'] = (bool) $row['has_vip'];
        $row['has_sofa'] = (bool) $row['has_sofa'];
        return $row;
    }

    public function find(int $showtimeId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, movie_id, hall_id, starts_at, ends_at, price_standard, price_vip, price_sofa,
                    (starts_at <= NOW()) AS is_started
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
    public function recent(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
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
             LIMIT ?'
        );
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findOverlap(int $hallId, string $newStart, string $newEnd, ?int $excludeShowtimeId = null): ?array
    {
        if ($excludeShowtimeId !== null) {
            $stmt = $this->pdo->prepare(
                'SELECT s.id, s.starts_at, s.ends_at, m.title AS movie_title
                 FROM showtimes s
                 JOIN movies m ON m.id = s.movie_id
                 WHERE s.hall_id = ?
                   AND s.id <> ?
                   AND s.starts_at < ?
                   AND s.ends_at > ?
                 LIMIT 1'
            );
            $stmt->execute([$hallId, $excludeShowtimeId, $newEnd, $newStart]);
        } else {
            $stmt = $this->pdo->prepare(
                'SELECT s.id, s.starts_at, s.ends_at, m.title AS movie_title
                 FROM showtimes s
                 JOIN movies m ON m.id = s.movie_id
                 WHERE s.hall_id = ?
                   AND s.starts_at < ?
                   AND s.ends_at > ?
                 LIMIT 1'
            );
            $stmt->execute([$hallId, $newEnd, $newStart]);
        }

        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function countByMovie(int $movieId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM showtimes WHERE movie_id = ?');
        $stmt->execute([$movieId]);
        return (int) $stmt->fetchColumn();
    }

    public function create(
        int $movieId,
        int $hallId,
        string $startsAt,
        string $endsAt,
        float $priceStandard,
        float $priceVip,
        float $priceSofa
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO showtimes (movie_id, hall_id, starts_at, ends_at, price_standard, price_vip, price_sofa)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$movieId, $hallId, $startsAt, $endsAt, $priceStandard, $priceVip, $priceSofa]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(
        int $showtimeId,
        int $movieId,
        int $hallId,
        string $startsAt,
        string $endsAt,
        float $priceStandard,
        float $priceVip,
        float $priceSofa
    ): void {
        $stmt = $this->pdo->prepare(
            'UPDATE showtimes
             SET movie_id = ?, hall_id = ?, starts_at = ?, ends_at = ?,
                 price_standard = ?, price_vip = ?, price_sofa = ?
             WHERE id = ?'
        );
        $stmt->execute([$movieId, $hallId, $startsAt, $endsAt, $priceStandard, $priceVip, $priceSofa, $showtimeId]);
    }

    public function delete(int $showtimeId): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM showtimes WHERE id = ?');
        $stmt->execute([$showtimeId]);
        return $stmt->rowCount();
    }
}
