<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight immutable HTTP request wrapper.
 */
final class Request
{
    public function __construct(
        private readonly string $method,
        private readonly string $route,
        private readonly string $lang,
        private readonly array $query,
        private readonly array $post,
        private readonly array $server
    ) {
    }

    public static function capture(string $lang, string $route): self
    {
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $route,
            $lang,
            $_GET,
            $_POST,
            $_SERVER
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function isPost(): bool
    {
        return $this->method === 'POST';
    }

    public function route(): string
    {
        return $this->route;
    }

    public function lang(): string
    {
        return $this->lang;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    public function queryInt(string $key, int $default = 0): int
    {
        $val = $this->query[$key] ?? null;
        return is_numeric($val) ? (int) $val : $default;
    }

    public function post(string $key, mixed $default = null): mixed
    {
        return $this->post[$key] ?? $default;
    }

    public function postInt(string $key, int $default = 0): int
    {
        $val = $this->post[$key] ?? null;
        return is_numeric($val) ? (int) $val : $default;
    }

    public function postFloat(string $key, float $default = 0.0): float
    {
        $val = $this->post[$key] ?? null;
        return is_numeric($val) ? (float) $val : $default;
    }

    public function inputInt(string $key, int $default = 0): int
    {
        if (isset($this->post[$key]) && is_numeric($this->post[$key])) {
            return (int) $this->post[$key];
        }
        return $this->queryInt($key, $default);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function queryString(): string
    {
        return (string) ($this->server['QUERY_STRING'] ?? '');
    }
}
