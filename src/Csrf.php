<?php

declare(strict_types=1);

/**
 * CSRF token generation and verification for every POST request (NFR-04).
 */
class Csrf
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

    /**
     * Validate CSRF token from POST body or X-CSRF-Token header.
     * Immediately rejects with HTTP 403 if invalid.
     */
    public static function requireValid(bool $jsonResponse = false): void
    {
        $submitted = $_POST['csrf_token']
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? null;

        if (!self::verify(is_string($submitted) ? $submitted : null)) {
            http_response_code(403);
            if ($jsonResponse) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok' => false,
                    'error' => 'CSRF token ไม่ถูกต้อง กรุณารีเฟรชหน้าแล้วลองใหม่',
                ], JSON_UNESCAPED_UNICODE);
            } else {
                $pageTitle = '403 - คำขอไม่ถูกต้อง';
                $errorMessage = 'CSRF token ไม่ถูกต้องหรือหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่อีกครั้ง';
                require __DIR__ . '/../views/error_403.php';
            }
            exit;
        }
    }
}
