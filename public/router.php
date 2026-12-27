<?php

declare(strict_types=1);

/**
 * Bilingual Front Controller / Router for SiamFilm.
 * Works with:
 * - PHP built-in server: php -S localhost:8000 -t public public/router.php
 * - Apache (Railway / XAMPP) via public/.htaccess
 */

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$rawPath = parse_url($requestUri, PHP_URL_PATH) ?: '/';
$queryString = $_SERVER['QUERY_STRING'] ?? '';

// Compute base path only for Apache subfolders (e.g. /SiamFilm/public); cli-server is always at /
$scriptDir = '';
if (PHP_SAPI !== 'cli-server') {
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    if ($scriptDir === '/' || $scriptDir === '.') {
        $scriptDir = '';
    }
}

$path = $rawPath;
if ($scriptDir !== '' && str_starts_with(strtolower($path), strtolower($scriptDir))) {
    $path = substr($path, strlen($scriptDir));
}
$path = '/' . ltrim($path, '/');

// 1. Let PHP built-in server serve existing static assets directly
if (PHP_SAPI === 'cli-server') {
    $staticFile = realpath(__DIR__ . $path);
    $publicRoot = realpath(__DIR__);
    if (
        $staticFile !== false
        && $publicRoot !== false
        && str_starts_with($staticFile, $publicRoot)
        && is_file($staticFile)
        && !str_ends_with(strtolower($staticFile), '.php')
    ) {
        return false;
    }
}

// 2. Root redirect: / or /index.php -> /th/
if ($path === '/' || $path === '/index.php') {
    $target = $scriptDir . '/th/' . ($queryString !== '' ? '?' . $queryString : '');
    header('Location: ' . $target, true, 302);
    exit;
}

// 3. Bare /th or /en -> redirect with trailing slash
if ($path === '/th' || $path === '/en') {
    $target = $scriptDir . $path . '/' . ($queryString !== '' ? '?' . $queryString : '');
    header('Location: ' . $target, true, 302);
    exit;
}

// 4. Match /th/... or /en/...
if (preg_match('#^/(th|en)(?:/(.*))?$#', $path, $m)) {
    $lang = $m[1];
    $subPath = trim($m[2] ?? '', '/');

    $routes = [
        ''                => 'index.php',
        'index.php'       => 'index.php',
        'login'           => 'login.php',
        'login.php'       => 'login.php',
        'register'        => 'register.php',
        'register.php'    => 'register.php',
        'logout'          => 'logout.php',
        'logout.php'      => 'logout.php',
        'showtimes'       => 'showtimes.php',
        'showtimes.php'   => 'showtimes.php',
        'seats'           => 'seats.php',
        'seats.php'       => 'seats.php',
        'book'            => 'book.php',
        'book.php'        => 'book.php',
        'checkout'        => 'checkout.php',
        'checkout.php'    => 'checkout.php',
        'payment'         => 'payment.php',
        'payment.php'     => 'payment.php',
        'ticket'          => 'ticket.php',
        'ticket.php'      => 'ticket.php',
        'my-tickets'      => 'my_tickets.php',
        'my_tickets'      => 'my_tickets.php',
        'my_tickets.php'  => 'my_tickets.php',
        'scan'            => 'scan.php',
        'scan.php'        => 'scan.php',
        'terms'           => 'terms.php',
        'terms.php'       => 'terms.php',
        'support'         => 'support.php',
        'support.php'     => 'support.php',
        'admin'           => 'admin/index.php',
        'admin/index.php' => 'admin/index.php',
        'api/seats'       => 'api/seats.php',
        'api/seats.php'   => 'api/seats.php',
        'api/scan'        => 'api/scan.php',
        'api/scan.php'    => 'api/scan.php',
    ];

    if (isset($routes[$subPath])) {
        $GLOBALS['SIAMFILM_LANG'] = $lang;
        $GLOBALS['SIAMFILM_ROUTE'] = $subPath;
        require __DIR__ . '/' . $routes[$subPath];
        exit;
    }

    // Unknown route under /th/ or /en/ -> 404
    $GLOBALS['SIAMFILM_LANG'] = $lang;
    $GLOBALS['SIAMFILM_ROUTE'] = $subPath;
    require_once __DIR__ . '/../src/bootstrap.php';
    http_response_code(404);
    $pageTitle = '404 | SiamFilm';
    require __DIR__ . '/../views/header.php';
    echo '<div class="sf-surface p-5 text-center mx-auto" style="max-width:480px;"><h1 class="h3 fw-semibold mb-2">404</h1><p class="text-secondary mb-4">' . e(t('error.not_found')) . '</p><a href="' . e(lang_url('')) . '" class="btn btn-sf-primary">' . e(t('common.back_home')) . '</a></div>';
    require __DIR__ . '/../views/footer.php';
    exit;
}

// 5. Fallback for non-prefixed legacy URLs (e.g. /login.php -> /th/login.php)
$legacyTarget = $scriptDir . '/th' . $path . ($queryString !== '' ? '?' . $queryString : '');
header('Location: ' . $legacyTarget, true, 302);
exit;
