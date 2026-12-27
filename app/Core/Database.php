<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Centralized PDO connection factory reading credentials from environment variables
 * and enforcing Asia/Bangkok (+07:00) timezone.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function getConnection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $url = Env::get('MYSQL_URL') ?: Env::get('DATABASE_URL');
        if ($url !== '') {
            $parts = parse_url($url);
            $host = $parts['host'] ?? '127.0.0.1';
            $port = (string) ($parts['port'] ?? 3306);
            $name = isset($parts['path']) ? ltrim($parts['path'], '/') : 'siamfilm';
            $user = isset($parts['user']) ? urldecode($parts['user']) : 'root';
            $pass = isset($parts['pass']) ? urldecode($parts['pass']) : '';
        } else {
            $host = Env::get('DB_HOST') ?: Env::get('MYSQLHOST', '127.0.0.1');
            $port = Env::get('DB_PORT') ?: Env::get('MYSQLPORT', '3306');
            $name = Env::get('DB_NAME') ?: Env::get('MYSQLDATABASE', 'siamfilm');
            $user = Env::get('DB_USER') ?: Env::get('MYSQLUSER', 'root');
            $pass = Env::get('DB_PASS') ?: Env::get('MYSQLPASSWORD', '');
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";

        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");

        self::$pdo = $pdo;
        return self::$pdo;
    }
}
