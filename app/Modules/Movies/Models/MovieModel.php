<?php

declare(strict_types=1);

namespace App\Modules\Movies\Models;

use PDO;

/**
 * Persistence layer for the movies table.
 */
final class MovieModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return $this->pdo->query(
            'SELECT id, title, duration_min, poster_url FROM movies ORDER BY id ASC'
        )->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allWithShowtimeCount(): array
    {
        return $this->pdo->query(
            'SELECT m.id, m.title, m.duration_min, m.poster_url,
                    COUNT(s.id) AS showtime_count
             FROM movies m
             LEFT JOIN showtimes s ON s.movie_id = m.id
             GROUP BY m.id
             ORDER BY m.id DESC'
        )->fetchAll();
    }

    public function find(int $movieId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, title, duration_min, poster_url FROM movies WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$movieId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $title, int $durationMin, string $posterUrl): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO movies (title, duration_min, poster_url) VALUES (?, ?, ?)');
        $stmt->execute([$title, $durationMin, $posterUrl]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $movieId, string $title, int $durationMin, string $posterUrl): void
    {
        $stmt = $this->pdo->prepare('UPDATE movies SET title = ?, duration_min = ?, poster_url = ? WHERE id = ?');
        $stmt->execute([$title, $durationMin, $posterUrl, $movieId]);
    }

    public function delete(int $movieId): int
    {
        $stmt = $this->pdo->prepare('DELETE FROM movies WHERE id = ?');
        $stmt->execute([$movieId]);
        return $stmt->rowCount();
    }
}
