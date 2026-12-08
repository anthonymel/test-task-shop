<?php

declare(strict_types=1);

namespace App\Http;

use App\Catalog\Catalog;
use App\Catalog\JsonCatalogRepository;
use App\Http\Controller\CartController;
use App\Http\Controller\CatalogController;
use App\Http\Controller\HealthController;
use App\Pricing\CartCalculator;
use App\Support\Clock;
use App\Support\SystemClock;

final class KernelFactory
{
    public static function create(Catalog $catalog, Clock $clock, bool $debug = false): Kernel
    {
        $calculator = new CartCalculator($catalog, $clock);
        $router = new Router();

        $router->get('/api/health', new HealthController());
        $router->get('/api/catalog', new CatalogController($catalog, $clock));
        $router->post('/api/cart/calculate', new CartController($calculator));

        return new Kernel($router, $debug);
    }

    public static function createDefault(?string $catalogPath = null, ?Clock $clock = null, bool $debug = false): Kernel
    {
        $path = $catalogPath ?? dirname(__DIR__, 2) . '/data/catalog.json';
        $catalog = (new JsonCatalogRepository($path))->load();

        return self::create($catalog, $clock ?? new SystemClock('Europe/Moscow'), $debug);
    }
}
