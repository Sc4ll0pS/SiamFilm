<?php

declare(strict_types=1);

namespace App\Core;

/**
 * One-time session flash messages.
 */
final class Flash
{
    public static function set(string $type, string $message): void
    {
        $_SESSION['flashes'][] = [
            'type'    => $type,
            'message' => $message,
        ];
    }

    /**
     * @return array<int, array{type: string, message: string}>
     */
    public static function getAll(): array
    {
        $flashes = $_SESSION['flashes'] ?? [];
        unset($_SESSION['flashes']);
        return $flashes;
    }
}
