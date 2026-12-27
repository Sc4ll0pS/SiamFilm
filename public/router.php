<?php

declare(strict_types=1);

use App\Core\Container;
use App\Core\Request;
use App\Core\Router;

/**
 * Single MVC Front Controller for SiamFilm.
 * Works with:
 * - PHP built-in server: php -S localhost:8000 -t public public/router.php
 * - Apache (Railway / XAMPP) via public/.htaccess
 */

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$rawPath = parse_url($requestUri, PHP_URL_PATH) ?: '/';
$queryString = $_SERVER['QUERY_STRING'] ?? '';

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

// 4. Match /th/... or /en/... and dispatch via MVC Router
if (preg_match('#^/(th|en)(?:/(.*))?$#', $path, $m)) {
    $lang = $m[1];
    $subPath = trim($m[2] ?? '', '/');

    $GLOBALS['SIAMFILM_LANG'] = $lang;
    $GLOBALS['SIAMFILM_ROUTE'] = $subPath;

    /** @var Container $container */
    $container = require __DIR__ . '/../app/bootstrap.php';

    $router = new Router();
    require __DIR__ . '/../routes/web.php';
    require __DIR__ . '/../routes/api.php';

    $request = Request::capture($lang, $subPath);
    $router->dispatch($request, $container);
    exit;
}

// 5. Fallback for non-prefixed legacy URLs (e.g. /login.php -> /th/login.php)
$legacyTarget = $scriptDir . '/th' . $path . ($queryString !== '' ? '?' . $queryString : '');
header('Location: ' . $legacyTarget, true, 302);
exit;
