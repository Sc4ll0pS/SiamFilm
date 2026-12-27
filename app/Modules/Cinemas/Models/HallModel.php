<?php

declare(strict_types=1);

namespace App\Modules\Cinemas\Models;

use PDO;

/**
 * Persistence layer for cinema halls and their seat tier capabilities.
 */
final class HallModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allWithTiers(): array
    {
        return $this->pdo->query(
            "SELECT h.id, h.name,
                    EXISTS(SELECT 1 FROM seats se WHERE se.hall_id = h.id AND se.seat_type = 'vip') AS has_vip,
                    EXISTS(SELECT 1 FROM seats se WHERE se.hall_id = h.id AND se.seat_type = 'sofa') AS has_sofa
             FROM halls h
             ORDER BY h.id ASC"
        )->fetchAll();
    }

    /**
     * Lock a hall row inside an active transaction to serialize showtime overlap checks (FR-11).
     */
    public function findForUpdate(int $hallId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name FROM halls WHERE id = ? FOR UPDATE');
        $stmt->execute([$hallId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @return array{has_vip: bool, has_sofa: bool}
     */
    public function getSeatTiers(int $hallId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                SUM(seat_type = 'vip') AS vip_count,
                SUM(seat_type = 'sofa') AS sofa_count
             FROM seats
             WHERE hall_id = ?"
        );
        $stmt->execute([$hallId]);
        $row = $stmt->fetch();
        return [
            'has_vip'  => ((int) ($row['vip_count'] ?? 0) > 0),
            'has_sofa' => ((int) ($row['sofa_count'] ?? 0) > 0),
        ];
    }
}
