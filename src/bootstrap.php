<?php

declare(strict_types=1);

// Enforce Thailand timezone (+07:00) in PHP (NFR-08)
date_default_timezone_set('Asia/Bangkok');

require_once __DIR__ . '/Env.php';
Env::load(__DIR__ . '/../.env');

require_once __DIR__ . '/Lang.php';
Lang::init();

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Csrf.php';
require_once __DIR__ . '/Flash.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/MovieRepository.php';
require_once __DIR__ . '/SeatService.php';
require_once __DIR__ . '/BookingService.php';
require_once __DIR__ . '/AdminService.php';
require_once __DIR__ . '/TicketScannerService.php';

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
 * Translate a key using the active language (th / en).
 *
 * @param array<string, string|int|float> $params
 */
function t(string $key, array $params = []): string
{
    return Lang::get($key, $params);
}

/**
 * Return a structured translation list (e.g. FAQ or Terms sections).
 *
 * @return array<int, array<string, string>>
 */
function t_list(string $key): array
{
    return Lang::list($key);
}

/**
 * Build an asset or root-relative URL (works in XAMPP subfolders, php -S, and Railway).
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
 * Build a language-prefixed URL (/th/... or /en/...).
 */
function lang_url(string $path = '', ?string $lang = null): string
{
    $code = $lang ?? Lang::current();
    $cleanPath = ltrim($path, '/');
    return base_url($code . '/' . $cleanPath);
}

/**
 * Build a URL that switches language while staying on the exact same page + query string.
 */
function switch_lang_url(string $targetLang): string
{
    $route = (string) ($GLOBALS['SIAMFILM_ROUTE'] ?? '');
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $url = lang_url($route, $targetLang);
    return $query !== '' ? $url . '?' . $query : $url;
}

/**
 * Redirect to a localized internal route and stop execution.
 */
function redirect(string $path): never
{
    header('Location: ' . lang_url($path));
    exit;
}

/**
 * Format a MySQL DATETIME string in the active language (Thai BE or English CE).
 */
function format_thai_date(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return $datetime;
    }

    if (Lang::current() === 'en') {
        return date('j M Y', $ts);
    }

    $months = [
        1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
        5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
        9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
    ];
    $day = (int) date('j', $ts);
    $month = $months[(int) date('n', $ts)] ?? '';
    $yearBE = (int) date('Y', $ts) + 543;
    return "{$day} {$month} {$yearBE}";
}

/**
 * Format a MySQL DATETIME string as HH:MM (24-hour).
 */
function format_time(string $datetime): string
{
    $ts = strtotime($datetime);
    return $ts === false ? $datetime : date('H:i', $ts);
}

/**
 * Resolve poster URL (supports both external http(s) URLs and local relative assets).
 */
function poster_src(?string $posterUrl): string
{
    $posterUrl = trim((string) $posterUrl);
    if ($posterUrl === '') {
        return base_url('assets/img/poster-1.svg');
    }
    if (str_starts_with($posterUrl, 'http://') || str_starts_with($posterUrl, 'https://')) {
        return $posterUrl;
    }
    return base_url($posterUrl);
}

/**
 * Render hall name with special styling for IUltra (blue) and 4DXS (red).
 */
function render_hall_name(string $hallName): string
{
    $upper = strtoupper(trim($hallName));
    if ($upper === 'IULTRA') {
        return '<span class="sf-hall-iultra">' . e($hallName) . '</span>';
    }
    if ($upper === '4DXS') {
        return '<span class="sf-hall-4dxs">' . e($hallName) . '</span>';
    }
    return e($hallName);
}
