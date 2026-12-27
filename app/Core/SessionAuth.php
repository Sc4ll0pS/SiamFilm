<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Session-backed authentication state and Role-Based Access Control (RBAC).
 * Separated cleanly from Auth business logic (AuthService) and User persistence (UserModel).
 */
final class SessionAuth
{
    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): int
    {
        $user = self::user();
        return $user !== null ? (int) $user['id'] : 0;
    }

    /**
     * @param string|string[] $roles
     */
    public static function hasRole(string|array $roles): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }
        $allowed = is_array($roles) ? $roles : [$roles];
        return in_array($user['role'], $allowed, true);
    }

    /**
     * @param array{id: int, name: string, email: string, role: string} $user
     */
    public static function signIn(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'    => (int) $user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ];
    }

    public static function signOut(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            Flash::set('warning', t('error.login_required'));
            Response::redirect(lang_url('login'));
        }
    }

    /**
     * @param string|string[] $roles
     */
    public static function requireRole(string|array $roles, bool $jsonResponse = false): void
    {
        if (!self::check()) {
            if ($jsonResponse) {
                Response::json(['ok' => false, 'error' => t('error.login_required')], 401);
            }
            Flash::set('warning', t('error.login_required'));
            Response::redirect(lang_url('login'));
        }

        if (!self::hasRole($roles)) {
            if ($jsonResponse) {
                Response::json(['ok' => false, 'error' => t('error.forbidden_body')], 403);
            }
            View::renderError(403, t('error.forbidden_title'), t('error.forbidden_body'));
            exit;
        }
    }
}
