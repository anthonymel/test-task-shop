<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Catalog\Catalog;
use DateTimeImmutable;
use DateTimeZone;

final class CatalogFixtures
{
    public static function standard(): Catalog
    {
        return Catalog::fromArray([
            'meta' => [
                'currency' => 'RUB',
                'timezone' => 'Europe/Moscow',
                'loyalty_percent' => 5,
            ],
            'legal_entities' => [
                ['id' => 'llc', 'name' => 'ООО «СпортПит»'],
                ['id' => 'ip', 'name' => 'ИП Иванов А. А.'],
            ],
            'categories' => [
                [
                    'id' => 'nutrition',
                    'name' => 'Питание',
                    'parent_id' => null,
                    'promotion' => ['percent' => 10, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'],
                ],
                ['id' => 'protein', 'name' => 'Протеин', 'parent_id' => 'nutrition'],
                [
                    'id' => 'sale',
                    'name' => 'Распродажа',
                    'parent_id' => null,
                    'promotion' => ['percent' => 20, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'],
                ],
                [
                    'id' => 'hidden',
                    'name' => 'Скрытая',
                    'parent_id' => null,
                    'hidden' => true,
                    'promotion' => ['percent' => 50, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'],
                ],
                [
                    'id' => 'hidden-child',
                    'name' => 'Скрытая дочерняя',
                    'parent_id' => 'hidden',
                    'promotion' => ['percent' => 40, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'],
                ],
                [
                    'id' => 'merch',
                    'name' => 'Мерч',
                    'parent_id' => null,
                    'promotion' => ['percent' => 15, 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'],
                ],
            ],
            'products' => [
                [
                    'id' => 'p1',
                    'sku' => 'P1',
                    'name' => 'Протеин',
                    'price' => 1000,
                    'category_ids' => ['protein'],
                    'legal_entity_id' => 'llc',
                ],
                [
                    'id' => 'p2',
                    'sku' => 'P2',
                    'name' => 'BCAA',
                    'price' => 1000,
                    'category_ids' => ['protein', 'sale'],
                    'legal_entity_id' => 'llc',
                ],
                [
                    'id' => 'p3',
                    'sku' => 'P3',
                    'name' => 'Скрытый товар',
                    'price' => 1000,
                    'category_ids' => ['hidden'],
                    'legal_entity_id' => 'llc',
                ],
                [
                    'id' => 'p3c',
                    'sku' => 'P3C',
                    'name' => 'Скрытый дочерний товар',
                    'price' => 1000,
                    'category_ids' => ['hidden-child'],
                    'legal_entity_id' => 'llc',
                ],
                [
                    'id' => 'p4',
                    'sku' => 'P4',
                    'name' => 'Футболка',
                    'price' => 500,
                    'category_ids' => ['merch'],
                    'legal_entity_id' => 'ip',
                ],
                [
                    'id' => 'p5',
                    'sku' => 'P5',
                    'name' => 'Ремни',
                    'price' => 333,
                    'category_ids' => [],
                    'legal_entity_id' => 'ip',
                ],
            ],
            'promo_codes' => [
                ['code' => 'TEN', 'percent' => 10, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'min_order_total' => 1000],
                ['code' => 'BIG', 'percent' => 20, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'min_order_total' => 5000],
                ['code' => 'NOMIN', 'percent' => 7, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'],
                ['code' => 'OLD', 'percent' => 50, 'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31'],
                ['code' => 'FUTURE', 'percent' => 15, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'],
                ['code' => 'FREE', 'percent' => 100, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31'],
            ],
            'delivery' => [
                'standard_cost' => 490,
                'express_cost' => 1290,
                'free_from' => 2000,
            ],
            'gift' => [
                'threshold' => 2000,
                'product' => [
                    'id' => 'gift',
                    'sku' => 'GIFT',
                    'name' => 'Шейкер (подарок)',
                    'legal_entity_id' => 'ip',
                ],
            ],
        ]);
    }

    public static function clock(): FrozenClock
    {
        return new FrozenClock(new DateTimeImmutable('2026-12-08 12:00:00', new DateTimeZone('Europe/Moscow')));
    }
}
