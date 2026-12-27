<?php

declare(strict_types=1);

// Enforce Thailand timezone (+07:00) in PHP (NFR-08)
date_default_timezone_set('Asia/Bangkok');

require_once __DIR__ . '/Env.php';
Env::load(__DIR__ . '/../.env');

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Csrf.php';
require_once __DIR__ . '/Flash.php';
require_once __DIR__ . '/Auth.php';

// Start session with safe cookie defaults
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Escape HTML output to prevent XSS (NFR-03).
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build a URL path that works both in XAMPP subfolders and on Railway root.
 */
function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $envBase = Env::get('APP_BASE_PATH', '');
        if ($envBase !== '') {
            $base = rtrim($envBase, '/');
        } else {
            $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
            $pubDir  = str_replace('\\', '/', realpath(__DIR__ . '/../public') ?: '');
            if ($docRoot !== '' && $pubDir !== '' && str_starts_with(strtolower($pubDir), strtolower($docRoot))) {
                $base = rtrim(substr($pubDir, strlen($docRoot)), '/');
            } else {
                $base = '';
            }
        }
    }

    $cleanPath = ltrim($path, '/');
    return $cleanPath === '' ? ($base === '' ? '/' : $base . '/') : $base . '/' . $cleanPath;
}

/**
 * Redirect to an internal page and stop execution.
 */
function redirect(string $path): never
{
    header('Location: ' . base_url($path));
    exit;
}
