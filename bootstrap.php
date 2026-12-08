<?php

declare(strict_types=1);

/**
 * Fallback autoloader for environments where Composer dependencies are not installed.
 * The HTTP API itself has no runtime dependencies, so `php -S ...` works without `composer install`.
 * Tests require Composer (PHPUnit is a dev dependency).
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $file = __DIR__ . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($file)) {
        require $file;
    }
});
