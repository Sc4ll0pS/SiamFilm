<?php

declare(strict_types=1);

namespace App\Core;

/**
 * PSR-4 style native autoloader mapping App\* to app/*.php.
 */
final class Autoloader
{
    public static function register(string $baseDir): void
    {
        $prefix = 'App\\';
        $prefixLen = strlen($prefix);
        $baseDir = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR;

        spl_autoload_register(static function (string $class) use ($prefix, $prefixLen, $baseDir): void {
            if (strncmp($prefix, $class, $prefixLen) !== 0) {
                return;
            }

            $relativeClass = substr($class, $prefixLen);
            $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass) . '.php';

            if (is_file($file)) {
                require_once $file;
            }
        });
    }
}
