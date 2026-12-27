<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\SessionAuth;
use App\Modules\Users\Models\UserModel;

/**
 * Authentication business logic (registration with Terms gate, password hashing, login).
 */
final class AuthService
{
    public function __construct(private readonly UserModel $users)
    {
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    public function register(
        string $name,
        string $email,
        string $password,
        bool $termsAccepted
    ): array {
        $name = trim($name);
        $email = strtolower(trim($email));

        if ($name === '' || mb_strlen($name) > 100) {
            return ['ok' => false, 'error' => t('auth.err_name')];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            return ['ok' => false, 'error' => t('auth.err_email')];
        }

        if (strlen($password) < 6) {
            return ['ok' => false, 'error' => t('auth.err_password_len')];
        }

        if (!$termsAccepted) {
            return ['ok' => false, 'error' => t('auth.err_terms_required')];
        }

        if ($this->users->existsByEmail($email)) {
            return ['ok' => false, 'error' => t('auth.err_email_taken')];
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $this->users->createCustomer($name, $email, $hash);

        return ['ok' => true, 'error' => null];
    }

    /**
     * @return array{ok: bool, error: ?string}
     */
    public function login(string $email, string $password): array
    {
        $email = strtolower(trim($email));

        if ($email === '' || $password === '') {
            return ['ok' => false, 'error' => t('auth.err_empty_login')];
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            return ['ok' => false, 'error' => t('auth.err_credentials')];
        }

        SessionAuth::signIn($user);
        return ['ok' => true, 'error' => null];
    }

    public function logout(): void
    {
        SessionAuth::signOut();
    }
}
