<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Presentation renderer separating shared layouts (views/layouts/) from module views.
 */
final class View
{
    /**
     * Render a module view wrapped in the shared header & footer layout.
     *
     * @param string               $moduleView Format: "ModuleName/view_name" (e.g. "Movies/index")
     * @param array<string, mixed> $data
     */
    public static function render(string $moduleView, array $data = [], int $status = 200): void
    {
        http_response_code($status);

        [$module, $view] = explode('/', $moduleView, 2);
        $viewPath = dirname(__DIR__) . "/Modules/{$module}/Views/{$view}.php";

        if (!is_file($viewPath)) {
            throw new \RuntimeException("View not found: {$moduleView}");
        }

        extract($data, EXTR_SKIP);

        $layoutsDir = dirname(__DIR__, 2) . '/views/layouts';
        require $layoutsDir . '/header.php';
        require $viewPath;
        require $layoutsDir . '/footer.php';
    }

    /**
     * Render a standardized HTTP error page (403, 404, etc.).
     */
    public static function renderError(int $status, string $pageTitle, string $errorMessage): void
    {
        http_response_code($status);
        $layoutsDir = dirname(__DIR__, 2) . '/views/layouts';
        $errorFile = $layoutsDir . "/error_{$status}.php";
        if (!is_file($errorFile)) {
            $errorFile = $layoutsDir . '/error_404.php';
        }
        require $errorFile;
    }
}
