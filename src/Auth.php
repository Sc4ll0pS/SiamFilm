<?php

declare(strict_types=1);

/**
 * Authentication and Role-Based Access Control (customer, staff, admin).
 */
class Auth
{
    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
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
     * Register a new customer account.
     *
     * @return array{ok: bool, error: ?string}
     */
    public static function register(string $name, string $email, string $password): array
    {
        $name = trim($name);
        $email = strtolower(trim($email));

        if ($name === '' || mb_strlen($name) > 100) {
            return ['ok' => false, 'error' => 'กรุณากรอกชื่อ-นามสกุล (ไม่เกิน 100 ตัวอักษร)'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            return ['ok' => false, 'error' => 'รูปแบบอีเมลไม่ถูกต้อง'];
        }

        if (strlen($password) < 6) {
            return ['ok' => false, 'error' => 'รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร'];
        }

        $pdo = Database::getConnection();

        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $checkStmt->execute([$email]);
        if ($checkStmt->fetch()) {
            return ['ok' => false, 'error' => 'อีเมลนี้ถูกใช้งานแล้ว กรุณาใช้อีเมลอื่น'];
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        $insertStmt = $pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        $insertStmt->execute([$name, $email, $hash, 'customer']);

        return ['ok' => true, 'error' => null];
    }

    /**
     * Authenticate user with email & password.
     *
     * @return array{ok: bool, error: ?string}
     */
    public static function login(string $email, string $password): array
    {
        $email = strtolower(trim($email));

        if ($email === '' || $password === '') {
            return ['ok' => false, 'error' => 'กรุณากรอกอีเมลและรหัสผ่าน'];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, name, email, password_hash, role FROM users WHERE email = ? LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            return ['ok' => false, 'error' => 'อีเมลหรือรหัสผ่านไม่ถูกต้อง'];
        }

        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'    => (int) $user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ];

        return ['ok' => true, 'error' => null];
    }

    public static function logout(): void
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
            Flash::set('warning', 'กรุณาเข้าสู่ระบบก่อนดำเนินการ');
            redirect('login.php');
        }
    }

    /**
     * Require user to be logged in AND have one of the allowed roles.
     * Logged-in users without permission receive HTTP 403 (AC-03).
     *
     * @param string|string[] $roles
     */
    public static function requireRole(string|array $roles, bool $jsonResponse = false): void
    {
        if (!self::check()) {
            if ($jsonResponse) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'กรุณาเข้าสู่ระบบ'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            Flash::set('warning', 'กรุณาเข้าสู่ระบบก่อนเข้าหน้านี้');
            redirect('login.php');
        }

        if (!self::hasRole($roles)) {
            http_response_code(403);
            if ($jsonResponse) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'คุณไม่มีสิทธิ์เข้าถึงส่วนนี้'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $pageTitle = '403 - ไม่มีสิทธิ์เข้าถึง';
            $errorMessage = 'บัญชีของคุณไม่มีสิทธิ์เข้าถึงหน้านี้';
            require __DIR__ . '/../views/error_403.php';
            exit;
        }
    }
}
