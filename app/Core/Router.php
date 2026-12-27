<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Centralized HTTP Router matching method + route slug to Controller::action via Container.
 */
final class Router
{
    /** @var array<string, array<string, array{0: class-string, 1: string}>> */
    private array $routes = [];

    /**
     * @param string|string[]             $methods HTTP verb(s), e.g. 'GET', 'POST', or ['GET', 'POST']
     * @param string|string[]             $paths   Route slug(s), e.g. ['login', 'login.php']
     * @param array{0: class-string, 1: string} $handler [ControllerClass::class, 'methodName']
     */
    public function add(string|array $methods, string|array $paths, array $handler): void
    {
        $methodList = is_array($methods) ? $methods : [$methods];
        $pathList = is_array($paths) ? $paths : [$paths];

        foreach ($methodList as $m) {
            $verb = strtoupper($m);
            foreach ($pathList as $p) {
                $slug = trim($p, '/');
                $this->routes[$slug][$verb] = $handler;
            }
        }
    }

    public function dispatch(Request $request, Container $container): void
    {
        $slug = trim($request->route(), '/');
        $method = $request->method();

        if (!isset($this->routes[$slug])) {
            View::renderError(404, '404 | SiamFilm', t('error.not_found'));
            return;
        }

        if (!isset($this->routes[$slug][$method])) {
            if (str_starts_with($slug, 'api/')) {
                Response::json(['ok' => false, 'error' => t('error.method_not_allowed')], 405);
            }
            http_response_code(405);
            View::renderError(404, '405 | SiamFilm', t('error.method_not_allowed'));
            return;
        }

        [$controllerClass, $action] = $this->routes[$slug][$method];
        $controller = $container->make($controllerClass);
        $controller->{$action}($request);
    }
}
