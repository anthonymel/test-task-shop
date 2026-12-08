<?php

declare(strict_types=1);

namespace App\Http\Presenter;

use App\Pricing\CalculatedCart;
use App\Pricing\CalculatedItem;
use App\Pricing\Payment;

final class CartPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(CalculatedCart $cart): array
    {
        $items = array_map(static fn (CalculatedItem $item): array => [
            'product_id' => $item->productId,
            'sku' => $item->sku,
            'name' => $item->name,
            'quantity' => $item->quantity,
            'unit_price' => $item->unitPrice,
            'base_total' => $item->baseTotal,
            'discount_percent' => $item->discountPercent,
            'loyalty_percent' => $item->loyaltyPercent,
            'promotion_percent' => $item->promotionPercent,
            'discount_total' => $item->discountTotal,
            'total' => $item->total,
            'legal_entity_id' => $item->legalEntityId,
            'is_gift' => $item->isGift,
            'applied_promotion' => $item->promotion === null ? null : [
                'category_id' => $item->promotion->categoryId,
                'category_name' => $item->promotion->categoryName,
                'percent' => $item->promotion->percent,
            ],
        ], $cart->items);

        return [
            'currency' => $cart->currency,
            'calculated_at' => $cart->calculatedAt,
            'customer' => [
                'is_registered' => $cart->customerRegistered,
                'loyalty_percent' => $cart->loyaltyPercent,
            ],
            'items' => $items,
            'promo_code' => $cart->promoCode === null ? null : [
                'code' => $cart->promoCode->code,
                'percent' => $cart->promoCode->percent,
                'discount' => $cart->promoCode->discount,
                'min_order_total' => $cart->promoCode->minOrderTotal,
            ],
            'totals' => [
                'items_base' => $cart->itemsBaseTotal,
                'items_discount' => $cart->itemsDiscountTotal,
                'items_total' => $cart->itemsTotal,
                'promo_discount' => $cart->promoDiscount,
                'goods_total' => $cart->goodsTotal,
                'delivery' => $cart->delivery->price,
                'grand_total' => $cart->grandTotal,
            ],
            'delivery' => [
                'method' => $cart->delivery->method->value,
                'base_price' => $cart->delivery->basePrice,
                'price' => $cart->delivery->price,
                'is_free' => $cart->delivery->isFree,
                'free_from' => $cart->delivery->freeFrom,
            ],
            'gift' => $cart->gift === null ? null : [
                'product_id' => $cart->gift->productId,
                'sku' => $cart->gift->sku,
                'name' => $cart->gift->name,
                'quantity' => $cart->gift->quantity,
                'threshold' => $cart->gift->threshold,
            ],
            'payments' => array_map(static fn (Payment $payment): array => [
                'legal_entity_id' => $payment->legalEntityId,
                'legal_entity_name' => $payment->legalEntityName,
                'amount' => $payment->amount,
            ], $cart->payments),
        ];
    }
}
