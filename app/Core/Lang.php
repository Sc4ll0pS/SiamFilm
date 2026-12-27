<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Bilingual (TH / EN) localization manager loading strings from lang/{code}.php.
 */
final class Lang
{
    private static string $current = 'th';

    /** @var array<string, mixed> */
    private static array $messages = [];

    private static bool $loaded = false;

    public static function init(): void
    {
        $lang = $GLOBALS['SIAMFILM_LANG'] ?? ($_GET['lang'] ?? 'th');
        self::set(is_string($lang) ? $lang : 'th');
    }

    public static function set(string $lang): void
    {
        $lang = in_array($lang, ['th', 'en'], true) ? $lang : 'th';
        self::$current = $lang;
        $file = dirname(__DIR__, 2) . '/lang/' . $lang . '.php';
        self::$messages = is_file($file) ? require $file : [];
        self::$loaded = true;
    }

    public static function current(): string
    {
        if (!self::$loaded) {
            self::init();
        }
        return self::$current;
    }

    /**
     * @param array<string, string|int|float> $params
     */
    public static function get(string $key, array $params = []): string
    {
        if (!self::$loaded) {
            self::init();
        }

        $value = self::$messages[$key] ?? $key;
        if (!is_string($value)) {
            return $key;
        }

        foreach ($params as $k => $v) {
            $value = str_replace(':' . $k, (string) $v, $value);
        }

        return $value;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public static function list(string $key): array
    {
        if (!self::$loaded) {
            self::init();
        }
        $value = self::$messages[$key] ?? [];
        return is_array($value) ? $value : [];
    }
}
