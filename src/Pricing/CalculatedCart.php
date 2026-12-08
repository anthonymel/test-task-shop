<?php

declare(strict_types=1);

namespace App\Pricing;

final readonly class CalculatedCart
{
    /**
     * @param list<CalculatedItem> $items
     * @param list<Payment>        $payments
     */
    public function __construct(
        public string $currency,
        public string $calculatedAt,
        public bool $customerRegistered,
        public int $loyaltyPercent,
        public array $items,
        public int $itemsBaseTotal,
        public int $itemsDiscountTotal,
        public int $itemsTotal,
        public ?AppliedPromoCode $promoCode,
        public int $promoDiscount,
        public int $goodsTotal,
        public DeliveryResult $delivery,
        public ?GiftResult $gift,
        public int $grandTotal,
        public array $payments,
    ) {
    }
}
