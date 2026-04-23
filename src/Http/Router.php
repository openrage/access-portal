<?php

declare(strict_types=1);

namespace App\Http;

class Router
{
    private array $routes = [];

    public function get(string $path, callable|array $handler): void
    {
        $this->addRoute('GET', $path, $handler);
    }

    public function post(string $path, callable|array $handler): void
    {
        $this->addRoute('POST', $path, $handler);
    }

    private function addRoute(string $method, string $path, callable|array $handler): void
    {
        $this->routes[$method][$path] = $handler;
    }

    public function dispatch(string $method, string $uri): Response
    {
        // Remove query string if present
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';

        // Exact match first
        if (isset($this->routes[$method][$path])) {
            return $this->callHandler($this->routes[$method][$path]);
        }

        // 404 Not Found
        return new Response(404, ["Content-Type" => "text/plain; charset=utf-8"], "404 Not Found\n");
    }

    private function callHandler(callable|array $handler): Response
    {
        if (is_callable($handler)) {
            return $handler();
        }

        // Handle [Controller::class, 'method']
        if (is_array($handler) && count($handler) === 2) {
            [$class, $method] = $handler;

            if (class_exists($class) && method_exists($class, $method)) {
                $instance = new $class();
                return $instance->$method();
            }

            throw new \RuntimeException("Controller method not found: {$class}::{$method}");
        }

        throw new \RuntimeException("Invalid handler");
    }
}
