<?php

declare(strict_types=1);

namespace App\Core;

/**
 * CSRF token generation and verification for every POST request (NFR-04).
 */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function input(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $submittedToken): bool
    {
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if ($sessionToken === '' || $submittedToken === null || $submittedToken === '') {
            return false;
        }
        return hash_equals($sessionToken, $submittedToken);
    }

    public static function requireValid(bool $jsonResponse = false): void
    {
        $submitted = $_POST['csrf_token']
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? null;

        if (!self::verify(is_string($submitted) ? $submitted : null)) {
            http_response_code(403);
            if ($jsonResponse) {
                Response::json(['ok' => false, 'error' => t('error.csrf')], 403);
            }
            View::renderError(403, t('error.forbidden_title'), t('error.csrf'));
            exit;
        }
    }
}
