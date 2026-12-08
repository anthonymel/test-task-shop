<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Pricing\CalculatedCart;
use App\Pricing\CartCalculator;
use App\Pricing\CartInput;
use App\Pricing\CartItemInput;
use App\Pricing\DeliveryMethod;
use App\Pricing\PricingException;
use App\Tests\Support\CatalogFixtures;
use PHPUnit\Framework\TestCase;

final class CartCalculatorTest extends TestCase
{
    public function testGuestGetsCategoryPromotionButNotLoyaltyDiscount(): void
    {
        $cart = $this->calculate([['p1', 1]]);
        $item = $cart->items[0];

        self::assertSame(10, $item->discountPercent);
        self::assertSame(100, $item->discountTotal);
        self::assertSame(900, $item->total);
        self::assertSame(900, $cart->itemsTotal);
        self::assertNull($cart->promoCode);
        self::assertSame(490, $cart->delivery->price);
        self::assertSame(1390, $cart->grandTotal);
    }

    public function testRegisteredCustomerGetsLoyaltyDiscountOnTopOfPromotion(): void
    {
        $cart = $this->calculate([['p1', 1]], registered: true);
        $item = $cart->items[0];

        self::assertSame(15, $item->discountPercent);
        self::assertSame(150, $item->discountTotal);
        self::assertSame(850, $item->total);
        self::assertSame(1340, $cart->grandTotal);
    }

    public function testOnlyTheBestCategoryPromotionIsApplied(): void
    {
        $cart = $this->calculate([['p2', 1]], registered: true);
        $item = $cart->items[0];

        self::assertSame(20, $item->promotionPercent);
        self::assertSame(25, $item->discountPercent);
        self::assertSame(250, $item->discountTotal);
        self::assertSame(750, $item->total);
        self::assertSame('sale', $item->promotion?->categoryId);
    }

    public function testHiddenCategoryPromotionIsIgnored(): void
    {
        $cart = $this->calculate([['p3', 1], ['p3c', 1]], registered: true);

        foreach ($cart->items as $item) {
            self::assertNull($item->promotion);
            self::assertSame(5, $item->discountPercent);
            self::assertSame(50, $item->discountTotal);
            self::assertSame(950, $item->total);
        }
    }

    public function testPromoCodeIsAppliedAfterLineDiscounts(): void
    {
        $cart = $this->calculate([['p1', 2]], registered: true, promoCode: 'TEN');

        self::assertNotNull($cart->promoCode);
        self::assertSame('TEN', $cart->promoCode->code);
        self::assertSame(1700, $cart->itemsTotal);
        self::assertSame(170, $cart->promoDiscount);
        self::assertSame(1530, $cart->goodsTotal);
        self::assertSame(490, $cart->delivery->price);
        self::assertSame(2020, $cart->grandTotal);
    }

    public function testPromoCodeLookupIsCaseInsensitive(): void
    {
        $cart = $this->calculate([['p1', 2]], registered: true, promoCode: ' ten ');

        self::assertSame('TEN', $cart->promoCode?->code);
    }

    public function testPromoCodeMinimumOrderTotalIsChecked(): void
    {
        $this->assertPricingError('promo_code_min_order_total', function (): void {
            $this->calculate([['p1', 2]], promoCode: 'BIG');
        });
    }

    public function testExpiredPromoCodeIsRejected(): void
    {
        $this->assertPricingError('promo_code_not_active', function (): void {
            $this->calculate([['p1', 1]], promoCode: 'OLD');
        });
    }

    public function testNotStartedPromoCodeIsRejected(): void
    {
        $this->assertPricingError('promo_code_not_active', function (): void {
            $this->calculate([['p1', 1]], promoCode: 'FUTURE');
        });
    }

    public function testUnknownPromoCodeIsRejected(): void
    {
        $this->assertPricingError('promo_code_not_found', function (): void {
            $this->calculate([['p1', 1]], promoCode: 'NOPE');
        });
    }

    public function testFreeDeliveryAndGiftAboveThreshold(): void
    {
        $cart = $this->calculate([['p1', 3]], registered: true);

        self::assertSame(2550, $cart->goodsTotal);
        self::assertTrue($cart->delivery->isFree);
        self::assertSame(0, $cart->delivery->price);
        self::assertSame(2550, $cart->grandTotal);

        self::assertNotNull($cart->gift);
        self::assertCount(2, $cart->items);

        $gift = $cart->items[1];
        self::assertTrue($gift->isGift);
        self::assertSame('gift', $gift->productId);
        self::assertSame(0, $gift->unitPrice);
        self::assertSame(0, $gift->total);
        self::assertSame('ip', $gift->legalEntityId);
    }

    public function testExpressDeliveryIsNeverFree(): void
    {
        $cart = $this->calculate([['p1', 3]], registered: true, delivery: DeliveryMethod::Express);

        self::assertFalse($cart->delivery->isFree);
        self::assertSame(1290, $cart->delivery->price);
        self::assertSame(3840, $cart->grandTotal);
        self::assertNotNull($cart->gift);
    }

    public function testNoGiftBelowThreshold(): void
    {
        $cart = $this->calculate([['p5', 1]], registered: true);

        self::assertSame(316, $cart->items[0]->total);
        self::assertNull($cart->gift);
        self::assertCount(1, $cart->items);
        self::assertSame(490, $cart->delivery->price);
        self::assertSame(806, $cart->grandTotal);
    }

    public function testDuplicateItemsAreMerged(): void
    {
        $cart = $this->calculate([['p1', 1], ['p1', 2]]);

        self::assertCount(2, $cart->items); // product + gift
        self::assertSame(3, $cart->items[0]->quantity);
        self::assertSame(3000, $cart->items[0]->baseTotal);
        self::assertSame(2700, $cart->items[0]->total);
    }

    public function testInvalidQuantityIsRejected(): void
    {
        $this->assertPricingError('invalid_quantity', function (): void {
            $this->calculate([['p1', 0]]);
        });
    }

    public function testPaymentsAreSplitBetweenLegalEntitiesAndSumToGrandTotal(): void
    {
        $cart = $this->calculate([['p1', 1], ['p5', 1]], registered: true);

        self::assertSame(1166, $cart->goodsTotal);
        self::assertSame(490, $cart->delivery->price);
        self::assertSame(1656, $cart->grandTotal);

        $amounts = [];

        foreach ($cart->payments as $payment) {
            $amounts[$payment->legalEntityId] = $payment->amount;
        }

        self::assertSame(['llc' => 1207, 'ip' => 449], $amounts);
        self::assertSame(1656, array_sum($amounts));
        self::assertSame('ООО «СпортПит»', $cart->payments[0]->legalEntityName);
    }

    public function testPromoCodeDiscountIsRoundedHalfUp(): void
    {
        $cart = $this->calculate([['p5', 3]], promoCode: 'NOMIN');

        self::assertSame(999, $cart->itemsTotal);
        self::assertSame(70, $cart->promoDiscount);
        self::assertSame(929, $cart->goodsTotal);
        self::assertSame(490, $cart->delivery->price);
        self::assertSame(1419, $cart->grandTotal);
    }

    public function testFullDiscountStillChargesDelivery(): void
    {
        $cart = $this->calculate([['p4', 1]], registered: true, promoCode: 'FREE');

        self::assertSame(400, $cart->itemsTotal);
        self::assertSame(400, $cart->promoDiscount);
        self::assertSame(0, $cart->goodsTotal);
        self::assertNull($cart->gift);
        self::assertSame(490, $cart->grandTotal);
        self::assertCount(1, $cart->payments);
        self::assertSame(490, $cart->payments[0]->amount);
    }

    /**
     * @param list<array{0: string, 1: int}> $lines
     */
    private function calculate(
        array $lines,
        bool $registered = false,
        ?string $promoCode = null,
        DeliveryMethod $delivery = DeliveryMethod::Standard,
    ): CalculatedCart {
        $items = [];

        foreach ($lines as [$productId, $quantity]) {
            $items[] = new CartItemInput($productId, $quantity);
        }

        $input = new CartInput(
            items: $items,
            customerRegistered: $registered,
            deliveryMethod: $delivery,
            promoCode: $promoCode,
        );

        return (new CartCalculator(CatalogFixtures::standard(), CatalogFixtures::clock()))->calculate($input);
    }

    private function assertPricingError(string $expectedCode, callable $callback): void
    {
        try {
            $callback();
        } catch (PricingException $exception) {
            self::assertSame($expectedCode, $exception->errorCode);

            return;
        }

        self::fail(sprintf('Expected PricingException with code "%s".', $expectedCode));
    }
}
