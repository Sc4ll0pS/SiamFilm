<?php

declare(strict_types=1);

namespace App\Modules\Users\Models;

use PDO;

/**
 * Persistence layer for the users table.
 */
final class UserModel
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function existsByEmail(string $email): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        return (bool) $stmt->fetch();
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, name, email, password_hash, role, terms_accepted_at
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createCustomer(string $name, string $email, string $passwordHash): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role, terms_accepted_at)
             VALUES (?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$name, $email, $passwordHash, 'customer']);
        return (int) $this->pdo->lastInsertId();
    }
}
