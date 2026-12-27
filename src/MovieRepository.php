<?php

declare(strict_types=1);

/**
 * Queries for movies and upcoming showtimes.
 * Enforces BR-05: only showtimes with starts_at > NOW() are listed for booking.
 */
class MovieRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getMoviesWithUpcomingShowtimes(): array
    {
        $pdo = Database::getConnection();

        $movies = $pdo->query(
            'SELECT id, title, duration_min, poster_url FROM movies ORDER BY id ASC'
        )->fetchAll();

        $showtimeRows = $pdo->query(
            'SELECT s.id, s.movie_id, s.hall_id, s.starts_at, s.ends_at,
                    s.price_standard, s.price_vip, s.price_sofa, h.name AS hall_name
             FROM showtimes s
             JOIN halls h ON h.id = s.hall_id
             WHERE s.starts_at > NOW()
             ORDER BY s.starts_at ASC'
        )->fetchAll();

        $byMovie = [];
        foreach ($showtimeRows as $st) {
            $byMovie[(int) $st['movie_id']][] = $st;
        }

        foreach ($movies as &$movie) {
            $movie['id'] = (int) $movie['id'];
            $movie['duration_min'] = (int) $movie['duration_min'];
            $movie['showtimes'] = $byMovie[$movie['id']] ?? [];
        }
        unset($movie);

        return $movies;
    }

    public static function findMovie(int $movieId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, title, duration_min, poster_url FROM movies WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$movieId]);
        $movie = $stmt->fetch();
        return $movie ?: null;
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function getUpcomingShowtimesGroupedByDate(int $movieId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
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

        $grouped = [];
        foreach ($rows as $row) {
            $row['has_vip'] = (bool) $row['has_vip'];
            $row['has_sofa'] = (bool) $row['has_sofa'];
            $dateKey = substr($row['starts_at'], 0, 10);
            $grouped[$dateKey][] = $row;
        }
        return $grouped;
    }

    public static function findShowtime(int $showtimeId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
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
}
