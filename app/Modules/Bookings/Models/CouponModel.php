<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Models;

use PDO;

/**
 * Persistence layer for the coupons table.
 */
final class CouponModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findActiveByCode(string $code): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, code, discount_percent FROM coupons WHERE code = ? AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([$code]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
