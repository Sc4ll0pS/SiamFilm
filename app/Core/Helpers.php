<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Lang;

/**
 * Global presentation & URL helpers used across views and controllers.
 */

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * @param array<string, string|int|float> $params
 */
function t(string $key, array $params = []): string
{
    return Lang::get($key, $params);
}

/**
 * @return array<int, array<string, string>>
 */
function t_list(string $key): array
{
    return Lang::list($key);
}

function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $envBase = Env::get('APP_BASE_PATH', '');
        if ($envBase !== '') {
            $base = rtrim($envBase, '/');
        } else {
            $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
            $pubDir  = str_replace('\\', '/', realpath(dirname(__DIR__, 2) . '/public') ?: '');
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

function lang_url(string $path = '', ?string $lang = null): string
{
    $code = $lang ?? Lang::current();
    $cleanPath = ltrim($path, '/');
    return base_url($code . '/' . $cleanPath);
}

function switch_lang_url(string $targetLang): string
{
    $route = (string) ($GLOBALS['SIAMFILM_ROUTE'] ?? '');
    $query = $_SERVER['QUERY_STRING'] ?? '';
    $url = lang_url($route, $targetLang);
    return $query !== '' ? $url . '?' . $query : $url;
}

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

function format_time(string $datetime): string
{
    $ts = strtotime($datetime);
    return $ts === false ? $datetime : date('H:i', $ts);
}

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
