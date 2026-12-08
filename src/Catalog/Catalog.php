<?php

declare(strict_types=1);

namespace App\Catalog;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class Catalog
{
    /** @var array<string, Category> */
    private readonly array $categories;

    /** @var array<string, Product> */
    private readonly array $products;

    /** @var array<string, PromoCode> keyed by upper-cased code */
    private readonly array $promoCodes;

    /** @var array<string, LegalEntity> */
    private readonly array $legalEntities;

    /**
     * @param array<string, Category>    $categories
     * @param array<string, Product>     $products
     * @param array<string, PromoCode>   $promoCodes
     * @param array<string, LegalEntity> $legalEntities
     */
    private function __construct(
        array $categories,
        array $products,
        array $promoCodes,
        array $legalEntities,
        private readonly DeliveryPolicy $delivery,
        private readonly ?GiftRule $gift,
        private readonly int $loyaltyPercent,
        private readonly string $currency,
        private readonly DateTimeZone $timezone,
    ) {
        $this->categories = $categories;
        $this->products = $products;
        $this->promoCodes = $promoCodes;
        $this->legalEntities = $legalEntities;
    }

    public static function fromArray(array $data): self
    {
        $meta = self::object($data, 'meta', []);
        $currency = self::optionalString($meta, 'currency', 'RUB', 'meta');
        $timezoneName = self::optionalString($meta, 'timezone', 'Europe/Moscow', 'meta');

        try {
            $timezone = new DateTimeZone($timezoneName);
        } catch (\Exception $exception) {
            throw new InvalidArgumentException(
                sprintf('Invalid timezone "%s" in catalog meta.', $timezoneName),
                0,
                $exception,
            );
        }

        $loyaltyPercent = self::intValue($meta, 'loyalty_percent', 5, 0, 100, 'meta');

        $legalEntities = [];
        foreach (self::listOfObjects($data, 'legal_entities') as $index => $rawEntity) {
            $id = self::requiredString($rawEntity, 'id', sprintf('legal_entities[%d]', $index));

            if (isset($legalEntities[$id])) {
                throw new InvalidArgumentException(sprintf('Duplicate legal entity id "%s".', $id));
            }

            $legalEntities[$id] = new LegalEntity(
                $id,
                self::requiredString($rawEntity, 'name', sprintf('legal_entities[%d]', $index)),
            );
        }

        if ($legalEntities === []) {
            throw new InvalidArgumentException('Catalog must contain at least one legal entity.');
        }

        $categories = [];
        foreach (self::listOfObjects($data, 'categories') as $index => $rawCategory) {
            $context = sprintf('categories[%d]', $index);
            $id = self::requiredString($rawCategory, 'id', $context);

            if (isset($categories[$id])) {
                throw new InvalidArgumentException(sprintf('Duplicate category id "%s".', $id));
            }

            $promotion = null;
            if (array_key_exists('promotion', $rawCategory) && $rawCategory['promotion'] !== null) {
                $rawPromotion = self::object($rawCategory, 'promotion');
                $promotion = new Promotion(
                    self::intValue($rawPromotion, 'percent', 0, 0, 100, $context . '.promotion'),
                    self::date($rawPromotion, 'starts_on', $context . '.promotion'),
                    self::date($rawPromotion, 'ends_on', $context . '.promotion'),
                );

                if ($promotion->startsOn > $promotion->endsOn) {
                    throw new InvalidArgumentException(sprintf('"%s.promotion" has starts_on after ends_on.', $context));
                }
            }

            $parentId = self::nullableString($rawCategory, 'parent_id', $context);

            $categories[$id] = new Category(
                $id,
                self::requiredString($rawCategory, 'name', $context),
                $parentId,
                self::boolValue($rawCategory, 'hidden', false, $context),
                $promotion,
            );
        }

        foreach ($categories as $category) {
            if ($category->parentId !== null && !isset($categories[$category->parentId])) {
                throw new InvalidArgumentException(sprintf(
                    'Category "%s" refers to unknown parent "%s".',
                    $category->id,
                    $category->parentId,
                ));
            }
        }

        self::assertNoCycles($categories);

        $products = [];
        foreach (self::listOfObjects($data, 'products') as $index => $rawProduct) {
            $context = sprintf('products[%d]', $index);
            $id = self::requiredString($rawProduct, 'id', $context);

            if (isset($products[$id])) {
                throw new InvalidArgumentException(sprintf('Duplicate product id "%s".', $id));
            }

            $categoryIds = [];
            $rawCategoryIds = $rawProduct['category_ids'] ?? [];

            if (!is_array($rawCategoryIds) || !array_is_list($rawCategoryIds)) {
                throw new InvalidArgumentException(sprintf('"%s.category_ids" must be an array.', $context));
            }

            foreach ($rawCategoryIds as $categoryIndex => $categoryId) {
                if (!is_string($categoryId) || !isset($categories[$categoryId])) {
                    throw new InvalidArgumentException(sprintf(
                        '"%s.category_ids[%d]" refers to an unknown category.',
                        $context,
                        $categoryIndex,
                    ));
                }

                $categoryIds[] = $categoryId;
            }

            $legalEntityId = self::requiredString($rawProduct, 'legal_entity_id', $context);
            if (!isset($legalEntities[$legalEntityId])) {
                throw new InvalidArgumentException(sprintf(
                    '"%s.legal_entity_id" refers to unknown legal entity "%s".',
                    $context,
                    $legalEntityId,
                ));
            }

            $products[$id] = new Product(
                $id,
                self::requiredString($rawProduct, 'sku', $context),
                self::requiredString($rawProduct, 'name', $context),
                self::intValue($rawProduct, 'price', 0, 0, PHP_INT_MAX, $context),
                $categoryIds,
                $legalEntityId,
            );
        }

        $promoCodes = [];
        foreach (self::listOfObjects($data, 'promo_codes', false) as $index => $rawPromoCode) {
            $context = sprintf('promo_codes[%d]', $index);
            $code = self::requiredString($rawPromoCode, 'code', $context);
            $key = self::normalizePromoCode($code);

            if (isset($promoCodes[$key])) {
                throw new InvalidArgumentException(sprintf('Duplicate promo code "%s".', $code));
            }

            $promoCode = new PromoCode(
                $code,
                self::intValue($rawPromoCode, 'percent', 0, 0, 100, $context),
                self::date($rawPromoCode, 'starts_on', $context),
                self::date($rawPromoCode, 'ends_on', $context),
                self::nullableInt($rawPromoCode, 'min_order_total', $context, 0),
            );

            if ($promoCode->startsOn > $promoCode->endsOn) {
                throw new InvalidArgumentException(sprintf('"%s" has starts_on after ends_on.', $context));
            }

            $promoCodes[$key] = $promoCode;
        }

        $rawDelivery = self::object($data, 'delivery');
        $delivery = new DeliveryPolicy(
            self::intValue($rawDelivery, 'standard_cost', 0, 0, PHP_INT_MAX, 'delivery'),
            self::intValue($rawDelivery, 'express_cost', 0, 0, PHP_INT_MAX, 'delivery'),
            self::intValue($rawDelivery, 'free_from', 0, 0, PHP_INT_MAX, 'delivery'),
        );

        $gift = null;
        if (array_key_exists('gift', $data) && $data['gift'] !== null) {
            $rawGift = self::object($data, 'gift');
            $rawGiftProduct = self::object($rawGift, 'product', []);
            $legalEntityId = self::requiredString($rawGiftProduct, 'legal_entity_id', 'gift.product');

            if (!isset($legalEntities[$legalEntityId])) {
                throw new InvalidArgumentException(sprintf(
                    '"gift.product.legal_entity_id" refers to unknown legal entity "%s".',
                    $legalEntityId,
                ));
            }

            $gift = new GiftRule(
                self::requiredString($rawGiftProduct, 'id', 'gift.product'),
                self::requiredString($rawGiftProduct, 'sku', 'gift.product'),
                self::requiredString($rawGiftProduct, 'name', 'gift.product'),
                self::intValue($rawGift, 'threshold', 0, 0, PHP_INT_MAX, 'gift'),
                $legalEntityId,
            );
        }

        return new self(
            $categories,
            $products,
            $promoCodes,
            $legalEntities,
            $delivery,
            $gift,
            $loyaltyPercent,
            $currency,
            $timezone,
        );
    }

    public function currency(): string
    {
        return $this->currency;
    }

    public function timezone(): DateTimeZone
    {
        return $this->timezone;
    }

    public function loyaltyPercent(): int
    {
        return $this->loyaltyPercent;
    }

    public function delivery(): DeliveryPolicy
    {
        return $this->delivery;
    }

    public function gift(): ?GiftRule
    {
        return $this->gift;
    }

    /** @return list<Category> */
    public function categories(): array
    {
        return array_values($this->categories);
    }

    /** @return list<Product> */
    public function products(): array
    {
        return array_values($this->products);
    }

    /** @return list<LegalEntity> */
    public function legalEntities(): array
    {
        return array_values($this->legalEntities);
    }

    public function product(string $id): ?Product
    {
        return $this->products[$id] ?? null;
    }

    public function legalEntity(string $id): ?LegalEntity
    {
        return $this->legalEntities[$id] ?? null;
    }

    public function promoCode(string $code): ?PromoCode
    {
        return $this->promoCodes[self::normalizePromoCode($code)] ?? null;
    }

    /**
     * Picks the single best active category promotion for a product.
     * Promotions of several matching categories are never summed.
     * Hidden categories (and their subcategories) never apply a promotion.
     */
    public function bestActivePromotion(Product $product, DateTimeImmutable $moment): ?PromotionApplication
    {
        $best = null;

        foreach ($product->categoryIds as $categoryId) {
            $category = $this->categories[$categoryId] ?? null;

            if ($category === null) {
                continue;
            }

            foreach ($this->categoryChain($category) as $node) {
                $promotion = $node->promotion;

                if ($promotion === null || !$promotion->isActiveOn($moment, $this->timezone)) {
                    continue;
                }

                if (!$this->isEffectivelyVisible($node)) {
                    continue;
                }

                if (
                    $best === null
                    || $promotion->percent > $best->percent
                    || ($promotion->percent === $best->percent && strcmp($node->id, $best->categoryId) < 0)
                ) {
                    $best = new PromotionApplication(
                        $node->id,
                        $node->name,
                        $promotion->percent,
                        $promotion->startsOn,
                        $promotion->endsOn,
                    );
                }
            }
        }

        return $best;
    }

    /**
     * @return list<Category> the category itself followed by its ancestors
     */
    private function categoryChain(Category $category): array
    {
        $chain = [];
        $seen = [];
        $current = $category;

        while ($current !== null) {
            if (isset($seen[$current->id])) {
                break;
            }

            $seen[$current->id] = true;
            $chain[] = $current;
            $current = $current->parentId !== null ? ($this->categories[$current->parentId] ?? null) : null;
        }

        return $chain;
    }

    private function isEffectivelyVisible(Category $category): bool
    {
        foreach ($this->categoryChain($category) as $node) {
            if ($node->hidden) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, Category> $categories
     */
    private static function assertNoCycles(array $categories): void
    {
        foreach ($categories as $category) {
            $seen = [];
            $current = $category;

            while ($current !== null) {
                if (isset($seen[$current->id])) {
                    throw new InvalidArgumentException(sprintf(
                        'Category "%s" has a cyclic parent chain.',
                        $category->id,
                    ));
                }

                $seen[$current->id] = true;
                $current = $current->parentId !== null ? ($categories[$current->parentId] ?? null) : null;
            }
        }
    }

    private static function normalizePromoCode(string $code): string
    {
        return strtoupper(trim($code));
    }

    private static function object(array $data, string $key, ?array $default = null): array
    {
        if (!array_key_exists($key, $data)) {
            if ($default !== null) {
                return $default;
            }

            throw new InvalidArgumentException(sprintf('Missing "%s" in catalog.', $key));
        }

        $value = $data[$key];

        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new InvalidArgumentException(sprintf('"%s" must be an object.', $key));
        }

        return $value;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function listOfObjects(array $data, string $key, bool $required = true): array
    {
        if (!array_key_exists($key, $data)) {
            if ($required) {
                throw new InvalidArgumentException(sprintf('Missing "%s" in catalog.', $key));
            }

            return [];
        }

        $value = $data[$key];

        if (!is_array($value) || !array_is_list($value)) {
            throw new InvalidArgumentException(sprintf('"%s" must be an array.', $key));
        }

        $result = [];

        foreach ($value as $index => $item) {
            if (!is_array($item) || ($item !== [] && array_is_list($item))) {
                throw new InvalidArgumentException(sprintf('"%s[%d]" must be an object.', $key, $index));
            }

            $result[] = $item;
        }

        return $result;
    }

    private static function requiredString(array $data, string $key, string $context): string
    {
        if (!array_key_exists($key, $data) || !is_string($data[$key]) || trim($data[$key]) === '') {
            throw new InvalidArgumentException(sprintf('"%s.%s" must be a non-empty string.', $context, $key));
        }

        return trim($data[$key]);
    }

    private static function optionalString(array $data, string $key, string $default, string $context): string
    {
        if (!array_key_exists($key, $data)) {
            return $default;
        }

        return self::requiredString($data, $key, $context);
    }

    private static function nullableString(array $data, string $key, string $context): ?string
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }

        return self::requiredString($data, $key, $context);
    }

    private static function intValue(array $data, string $key, int $default, int $min, int $max, string $context): int
    {
        if (!array_key_exists($key, $data)) {
            return $default;
        }

        $value = $data[$key];

        if (!is_int($value) || $value < $min || $value > $max) {
            throw new InvalidArgumentException(sprintf(
                '"%s.%s" must be an integer between %d and %d.',
                $context,
                $key,
                $min,
                $max,
            ));
        }

        return $value;
    }

    private static function nullableInt(
        array $data,
        string $key,
        string $context,
        int $min,
    ): ?int {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }

        $value = $data[$key];

        if (!is_int($value) || $value < $min) {
            throw new InvalidArgumentException(sprintf(
                '"%s.%s" must be an integer greater than or equal to %d.',
                $context,
                $key,
                $min,
            ));
        }

        return $value;
    }

    private static function boolValue(array $data, string $key, bool $default, string $context): bool
    {
        if (!array_key_exists($key, $data)) {
            return $default;
        }

        if (!is_bool($data[$key])) {
            throw new InvalidArgumentException(sprintf('"%s.%s" must be a boolean.', $context, $key));
        }

        return $data[$key];
    }

    private static function date(array $data, string $key, string $context): string
    {
        $value = self::requiredString($data, $key, $context);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($parsed === false || $parsed->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException(sprintf(
                '"%s.%s" must be a date in YYYY-MM-DD format.',
                $context,
                $key,
            ));
        }

        return $value;
    }
}
