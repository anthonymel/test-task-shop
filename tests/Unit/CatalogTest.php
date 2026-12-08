<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Catalog\Catalog;
use App\Tests\Support\CatalogFixtures;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class CatalogTest extends TestCase
{
    private Catalog $catalog;
    private DateTimeZone $timezone;

    protected function setUp(): void
    {
        $this->catalog = CatalogFixtures::standard();
        $this->timezone = new DateTimeZone('Europe/Moscow');
    }

    public function testInheritedPromotionAppliesToSubcategory(): void
    {
        $promotion = $this->catalog->bestActivePromotion(
            $this->catalog->product('p1'),
            new DateTimeImmutable('2026-12-08 12:00:00', $this->timezone),
        );

        self::assertNotNull($promotion);
        self::assertSame('nutrition', $promotion->categoryId);
        self::assertSame(10, $promotion->percent);
    }

    public function testSeveralCategoryPromotionsAreNotSummed(): void
    {
        $promotion = $this->catalog->bestActivePromotion(
            $this->catalog->product('p2'),
            new DateTimeImmutable('2026-12-08 12:00:00', $this->timezone),
        );

        self::assertNotNull($promotion);
        self::assertSame('sale', $promotion->categoryId);
        self::assertSame(20, $promotion->percent);
    }

    public function testHiddenCategoryPromotionIsIgnored(): void
    {
        $moment = new DateTimeImmutable('2026-12-08 12:00:00', $this->timezone);

        self::assertNull($this->catalog->bestActivePromotion($this->catalog->product('p3'), $moment));
        self::assertNull($this->catalog->bestActivePromotion($this->catalog->product('p3c'), $moment));
    }

    public function testPromotionDatesAreInclusiveInMoscowTime(): void
    {
        $product = $this->catalog->product('p1');
        $utc = new DateTimeZone('UTC');

        // 2026-12-01 00:00 MSK == 2026-11-30 21:00 UTC.
        self::assertNotNull($this->catalog->bestActivePromotion(
            $product,
            new DateTimeImmutable('2026-11-30 21:00:00', $utc),
        ));

        // 2026-11-30 23:59 MSK == 2026-11-30 20:59 UTC.
        self::assertNull($this->catalog->bestActivePromotion(
            $product,
            new DateTimeImmutable('2026-11-30 20:59:59', $utc),
        ));

        // 2026-12-31 23:59 MSK == 2026-12-31 20:59 UTC.
        self::assertNotNull($this->catalog->bestActivePromotion(
            $product,
            new DateTimeImmutable('2026-12-31 20:59:59', $utc),
        ));

        // 2027-01-01 00:00 MSK == 2026-12-31 21:00 UTC.
        self::assertNull($this->catalog->bestActivePromotion(
            $product,
            new DateTimeImmutable('2026-12-31 21:00:00', $utc),
        ));
    }

    public function testPromoCodeLookupIsCaseInsensitive(): void
    {
        self::assertNotNull($this->catalog->promoCode('ten'));
        self::assertSame('TEN', $this->catalog->promoCode(' ten ')?->code);
        self::assertNull($this->catalog->promoCode('does-not-exist'));
    }

    public function testCatalogIsValidated(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Catalog::fromArray([
            'legal_entities' => [['id' => 'llc', 'name' => 'LLC']],
            'categories' => [['id' => 'a', 'name' => 'A', 'parent_id' => 'b']],
            'products' => [],
            'delivery' => ['standard_cost' => 490, 'express_cost' => 1290, 'free_from' => 10000],
        ]);
    }
}
