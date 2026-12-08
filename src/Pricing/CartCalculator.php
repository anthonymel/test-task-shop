<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Catalog\Catalog;
use App\Support\Clock;
use App\Support\Money;

final class CartCalculator
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly Clock $clock,
    ) {
    }

    public function calculate(CartInput $input): CalculatedCart
    {
        $now = $this->clock->now();
        $loyaltyPercent = $input->customerRegistered ? $this->catalog->loyaltyPercent() : 0;

        $items = [];
        $itemsBaseTotal = 0;
        $itemsTotal = 0;

        foreach ($this->mergeItems($input->items) as $line) {
            $product = $this->catalog->product($line->productId);

            if ($product === null) {
                $message = sprintf('Товар «%s» не найден.', $line->productId);

                throw new PricingException('unknown_product', $message, [
                    ['field' => 'items', 'message' => $message],
                ]);
            }

            $promotion = $this->catalog->bestActivePromotion($product, $now);
            $promotionPercent = $promotion?->percent ?? 0;
            $discountPercent = min(100, $loyaltyPercent + $promotionPercent);

            $baseTotal = $product->price * $line->quantity;
            $discountTotal = Money::percent($baseTotal, $discountPercent);
            $total = $baseTotal - $discountTotal;

            $items[] = new CalculatedItem(
                productId: $product->id,
                sku: $product->sku,
                name: $product->name,
                quantity: $line->quantity,
                unitPrice: $product->price,
                baseTotal: $baseTotal,
                discountPercent: $discountPercent,
                loyaltyPercent: $loyaltyPercent,
                promotionPercent: $promotionPercent,
                discountTotal: $discountTotal,
                total: $total,
                legalEntityId: $product->legalEntityId,
                isGift: false,
                promotion: $promotion,
            );

            $itemsBaseTotal += $baseTotal;
            $itemsTotal += $total;
        }

        $itemsDiscountTotal = $itemsBaseTotal - $itemsTotal;

        $promoCode = null;
        $promoDiscount = 0;

        if ($input->promoCode !== null) {
            $code = $this->catalog->promoCode($input->promoCode);

            if ($code === null) {
                $message = sprintf('Промокод «%s» не найден.', $input->promoCode);

                throw new PricingException('promo_code_not_found', $message, [
                    ['field' => 'promo_code', 'message' => $message],
                ]);
            }

            if (!$code->isActiveOn($now, $this->catalog->timezone())) {
                $message = sprintf('Промокод «%s» не действует: истёк срок действия или он ещё не начался.', $code->code);

                throw new PricingException('promo_code_not_active', $message, [
                    ['field' => 'promo_code', 'message' => $message],
                ]);
            }

            if ($code->minOrderTotal !== null && $itemsTotal < $code->minOrderTotal) {
                $message = sprintf(
                    'Промокод «%s» действует при сумме заказа от %d ₽.',
                    $code->code,
                    $code->minOrderTotal,
                );

                throw new PricingException('promo_code_min_order_total', $message, [
                    ['field' => 'promo_code', 'message' => $message],
                ]);
            }

            $promoDiscount = Money::percent($itemsTotal, $code->percent);
            $promoCode = new AppliedPromoCode($code->code, $code->percent, $promoDiscount, $code->minOrderTotal);
        }

        $goodsTotal = $itemsTotal - $promoDiscount;

        $gift = null;
        $giftRule = $this->catalog->gift();

        if ($giftRule !== null && $goodsTotal >= $giftRule->threshold) {
            $items[] = new CalculatedItem(
                productId: $giftRule->productId,
                sku: $giftRule->sku,
                name: $giftRule->name,
                quantity: 1,
                unitPrice: 0,
                baseTotal: 0,
                discountPercent: 0,
                loyaltyPercent: 0,
                promotionPercent: 0,
                discountTotal: 0,
                total: 0,
                legalEntityId: $giftRule->legalEntityId,
                isGift: true,
                promotion: null,
            );

            $gift = new GiftResult(
                $giftRule->productId,
                $giftRule->sku,
                $giftRule->name,
                1,
                $giftRule->threshold,
            );
        }

        $deliveryPolicy = $this->catalog->delivery();
        $isFreeDelivery = $input->deliveryMethod === DeliveryMethod::Standard
            && $goodsTotal >= $deliveryPolicy->freeFrom;

        $deliveryPrice = match ($input->deliveryMethod) {
            DeliveryMethod::Standard => $isFreeDelivery ? 0 : $deliveryPolicy->standardCost,
            // Express delivery is never free, even above the threshold.
            DeliveryMethod::Express => $deliveryPolicy->expressCost,
        };

        $delivery = new DeliveryResult(
            method: $input->deliveryMethod,
            basePrice: $input->deliveryMethod === DeliveryMethod::Express
                ? $deliveryPolicy->expressCost
                : $deliveryPolicy->standardCost,
            price: $deliveryPrice,
            isFree: $isFreeDelivery,
            freeFrom: $deliveryPolicy->freeFrom,
        );

        $grandTotal = $goodsTotal + $deliveryPrice;

        return new CalculatedCart(
            currency: $this->catalog->currency(),
            calculatedAt: $now->format(DATE_ATOM),
            customerRegistered: $input->customerRegistered,
            loyaltyPercent: $loyaltyPercent,
            items: $items,
            itemsBaseTotal: $itemsBaseTotal,
            itemsDiscountTotal: $itemsDiscountTotal,
            itemsTotal: $itemsTotal,
            promoCode: $promoCode,
            promoDiscount: $promoDiscount,
            goodsTotal: $goodsTotal,
            delivery: $delivery,
            gift: $gift,
            grandTotal: $grandTotal,
            payments: $this->splitPayments($items, $goodsTotal, $deliveryPrice, $grandTotal),
        );
    }

    /**
     * Duplicate product ids are merged into a single line, preserving the first occurrence order.
     *
     * @param list<CartItemInput> $items
     * @return list<CartItemInput>
     */
    private function mergeItems(array $items): array
    {
        $merged = [];

        foreach ($items as $item) {
            if ($item->quantity < 1) {
                throw new PricingException('invalid_quantity', 'Количество товара должно быть не меньше 1.');
            }

            $quantity = ($merged[$item->productId]->quantity ?? 0) + $item->quantity;

            if ($quantity > CartItemInput::MAX_QUANTITY) {
                throw new PricingException(
                    'invalid_quantity',
                    sprintf('Количество одного товара не может превышать %d.', CartItemInput::MAX_QUANTITY),
                    [['field' => 'items', 'message' => sprintf(
                        'Количество одного товара не может превышать %d.',
                        CartItemInput::MAX_QUANTITY,
                    )]],
                );
            }

            $merged[$item->productId] = new CartItemInput($item->productId, $quantity);
        }

        return array_values($merged);
    }

    /**
     * Splits the payable amount between legal entities proportionally to their line totals.
     * Delivery is split by the same weights. The sum of payments always equals the grand total.
     *
     * @param list<CalculatedItem> $items
     * @return list<Payment>
     */
    private function splitPayments(array $items, int $goodsTotal, int $deliveryPrice, int $grandTotal): array
    {
        $weights = [];

        foreach ($items as $item) {
            $weights[$item->legalEntityId] = ($weights[$item->legalEntityId] ?? 0) + $item->total;
        }

        if ($weights === []) {
            return [];
        }

        if (array_sum($weights) === 0) {
            // Everything is covered by a 100% promo code: fall back to the base totals.
            $fallback = [];

            foreach ($items as $item) {
                $fallback[$item->legalEntityId] = ($fallback[$item->legalEntityId] ?? 0) + $item->baseTotal;
            }

            if (array_sum($fallback) > 0) {
                $weights = $fallback;
            }
        }

        $goodsShares = Money::allocate($goodsTotal, $weights);
        $deliveryShares = Money::allocate($deliveryPrice, $weights);

        $payments = [];
        $allocated = 0;

        foreach ($weights as $legalEntityId => $weight) {
            $amount = $goodsShares[$legalEntityId] + $deliveryShares[$legalEntityId];

            if ($amount <= 0) {
                continue;
            }

            $legalEntity = $this->catalog->legalEntity($legalEntityId);

            $payments[] = new Payment(
                $legalEntityId,
                $legalEntity?->name ?? $legalEntityId,
                $amount,
            );

            $allocated += $amount;
        }

        if ($payments !== [] && $allocated !== $grandTotal) {
            // Defensive: allocation must not lose or create rubles.
            $lastIndex = array_key_last($payments);
            $last = $payments[$lastIndex];
            $payments[$lastIndex] = new Payment(
                $last->legalEntityId,
                $last->legalEntityName,
                $last->amount + ($grandTotal - $allocated),
            );
        }

        return $payments;
    }
}
