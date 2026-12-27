<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Base Controller providing concise helpers for Views, JSON, Redirects, and Error pages.
 */
abstract class Controller
{
    /**
     * @param array<string, mixed> $data
     */
    protected function render(string $moduleView, array $data = [], int $status = 200): void
    {
        View::render($moduleView, $data, $status);
    }

    /**
     * @param array<string, mixed> $payload
     */
    protected function json(array $payload, int $status = 200): never
    {
        Response::json($payload, $status);
    }

    protected function redirectTo(string $route): never
    {
        Response::redirect(lang_url($route));
    }

    protected function abort(int $status, string $message): never
    {
        $title = $status === 403 ? t('error.forbidden_title') : "{$status} | SiamFilm";
        View::renderError($status, $title, $message);
        exit;
    }
}
