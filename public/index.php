<?php

declare(strict_types=1);

use App\Http\KernelFactory;
use App\Http\Request;

$root = dirname(__DIR__);

$composerAutoload = $root . '/vendor/autoload.php';

if (is_file($composerAutoload)) {
    require $composerAutoload;
} else {
    require $root . '/bootstrap.php';
}

$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';

// Let the PHP built-in server serve static files (JS/CSS/images) itself.
if (PHP_SAPI === 'cli-server' && $path !== '/' && $path !== '/index.php' && is_file(__DIR__ . $path)) {
    return false;
}

// Simple single-page cart demo.
if ($path === '/' || $path === '/index.html') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__ . '/index.html');

    return;
}

$debug = filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL);
$catalogPath = getenv('CATALOG_PATH') ?: null;

$kernel = KernelFactory::createDefault($catalogPath, null, $debug);
$response = $kernel->handle(Request::fromGlobals());
$response->send();
