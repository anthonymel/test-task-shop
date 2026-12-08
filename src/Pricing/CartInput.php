<?php

declare(strict_types=1);

namespace App\Pricing;

final readonly class CartInput
{
    /**
     * @param list<CartItemInput> $items
     */
    public function __construct(
        public array $items,
        public bool $customerRegistered = false,
        public DeliveryMethod $deliveryMethod = DeliveryMethod::Standard,
        public ?string $promoCode = null,
    ) {
    }
}
