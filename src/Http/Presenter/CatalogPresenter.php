<?php

declare(strict_types=1);

namespace App\Http\Presenter;

use App\Catalog\Catalog;
use App\Catalog\Category;
use App\Catalog\Product;
use DateTimeImmutable;

final class CatalogPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(Catalog $catalog, DateTimeImmutable $now): array
    {
        $timezone = $catalog->timezone();
        $today = $now->setTimezone($timezone)->format('Y-m-d');
        $loyaltyPercent = $catalog->loyaltyPercent();

        $categories = array_map(static function (Category $category) use ($today): array {
            $promotion = $category->promotion;

            return [
                'id' => $category->id,
                'name' => $category->name,
                'parent_id' => $category->parentId,
                'hidden' => $category->hidden,
                'promotion' => $promotion === null ? null : [
                    'percent' => $promotion->percent,
                    'starts_on' => $promotion->startsOn,
                    'ends_on' => $promotion->endsOn,
                    'active' => $promotion->startsOn <= $today && $today <= $promotion->endsOn,
                ],
            ];
        }, $catalog->categories());

        $products = array_map(static function (Product $product) use ($catalog, $now, $loyaltyPercent): array {
            $promotion = $catalog->bestActivePromotion($product, $now);

            return [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'price' => $product->price,
                'category_ids' => $product->categoryIds,
                'legal_entity_id' => $product->legalEntityId,
                'active_promotion' => $promotion === null ? null : [
                    'category_id' => $promotion->categoryId,
                    'category_name' => $promotion->categoryName,
                    'percent' => $promotion->percent,
                ],
                'max_discount_percent' => min(100, $loyaltyPercent + ($promotion?->percent ?? 0)),
            ];
        }, $catalog->products());

        $delivery = $catalog->delivery();
        $gift = $catalog->gift();

        return [
            'currency' => $catalog->currency(),
            'timezone' => $timezone->getName(),
            'calculated_at' => $now->format(DATE_ATOM),
            'loyalty_percent' => $loyaltyPercent,
            'delivery' => [
                'standard_cost' => $delivery->standardCost,
                'express_cost' => $delivery->expressCost,
                'free_from' => $delivery->freeFrom,
                'express_never_free' => true,
            ],
            'gift' => $gift === null ? null : [
                'threshold' => $gift->threshold,
                'product_id' => $gift->productId,
                'name' => $gift->name,
            ],
            'categories' => $categories,
            'products' => $products,
        ];
    }
}
