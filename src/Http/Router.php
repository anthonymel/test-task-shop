<?php

declare(strict_types=1);

namespace App\Http;

final class Router
{
    /** @var array<string, array<string, callable(Request): Response>> */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    private function add(string $method, string $path, callable $handler): void
    {
        $this->routes[$this->normalize($path)][strtoupper($method)] = $handler;
    }

    /**
     * @return callable(Request): Response
     */
    public function match(string $method, string $path): callable
    {
        $method = strtoupper($method);
        $normalized = $this->normalize($path);

        if (!isset($this->routes[$normalized])) {
            throw new HttpException(404, 'not_found', sprintf('Маршрут %s %s не найден.', $method, $normalized));
        }

        if (!isset($this->routes[$normalized][$method])) {
            throw new HttpException(
                405,
                'method_not_allowed',
                sprintf('Метод %s не поддерживается для %s.', $method, $normalized),
            );
        }

        return $this->routes[$normalized][$method];
    }

    private function normalize(string $path): string
    {
        $path = '/' . trim($path, '/');

        return $path === '' ? '/' : $path;
    }
}
