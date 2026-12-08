<?php

declare(strict_types=1);

namespace App\Http;

final readonly class Request
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $body = '',
        public array $headers = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        $body = (string) file_get_contents('php://input');

        return new self($method, $path, $body);
    }

    public static function create(string $method, string $path, string $body = ''): self
    {
        return new self(strtoupper($method), $path, $body);
    }
}
