<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\SessionAuth;
use App\Modules\Auth\Services\AuthService;
use Throwable;

/**
 * HTTP controller for Sign In, Registration (with Terms gate), and Sign Out.
 */
final class AuthController extends Controller
{
    public function __construct(private readonly AuthService $authService)
    {
    }

    public function showLogin(Request $request): void
    {
        if (SessionAuth::check()) {
            $this->redirectTo('');
        }

        $this->render('Auth/login', [
            'pageTitle' => t('auth.login_title'),
            'error'     => null,
            'email'     => '',
        ]);
    }

    public function login(Request $request): void
    {
        if (SessionAuth::check()) {
            $this->redirectTo('');
        }

        Csrf::requireValid();

        $email = (string) $request->post('email', '');
        $password = (string) $request->post('password', '');
        $error = null;

        try {
            $result = $this->authService->login($email, $password);
            if ($result['ok']) {
                Flash::set('success', t('auth.login_success'));
                $this->redirectTo('');
            }
            $error = $result['error'];
        } catch (Throwable $e) {
            $error = t('error.db');
        }

        $this->render('Auth/login', [
            'pageTitle' => t('auth.login_title'),
            'error'     => $error,
            'email'     => $email,
        ]);
    }

    public function showRegister(Request $request): void
    {
        if (SessionAuth::check()) {
            $this->redirectTo('');
        }

        $this->render('Auth/register', [
            'pageTitle'     => t('auth.register_title'),
            'error'         => null,
            'name'          => '',
            'email'         => '',
            'termsSections' => t_list('terms.sections'),
        ]);
    }

    public function register(Request $request): void
    {
        if (SessionAuth::check()) {
            $this->redirectTo('');
        }

        Csrf::requireValid();

        $name = (string) $request->post('name', '');
        $email = (string) $request->post('email', '');
        $password = (string) $request->post('password', '');
        $confirmPassword = (string) $request->post('confirm_password', '');
        $termsAccepted = ($request->post('terms_accepted') === '1')
            && ($request->post('terms_scrolled') === '1');

        $status = 200;
        $error = null;

        if ($password !== $confirmPassword) {
            $status = 400;
            $error = t('auth.err_password_match');
        } elseif (!$termsAccepted) {
            $status = 400;
            $error = t('auth.err_terms_required');
        } else {
            try {
                $result = $this->authService->register($name, $email, $password, true);
                if ($result['ok']) {
                    Flash::set('success', t('auth.register_success'));
                    $this->redirectTo('login');
                }
                $status = 400;
                $error = $result['error'];
            } catch (Throwable $e) {
                $status = 500;
                $error = t('error.db');
            }
        }

        $this->render('Auth/register', [
            'pageTitle'     => t('auth.register_title'),
            'error'         => $error,
            'name'          => $name,
            'email'         => $email,
            'termsSections' => t_list('terms.sections'),
        ], $status);
    }

    public function logout(Request $request): void
    {
        Csrf::requireValid();
        $this->authService->logout();
        session_start();
        Flash::set('info', t('auth.logout_success'));
        $this->redirectTo('');
    }
}
