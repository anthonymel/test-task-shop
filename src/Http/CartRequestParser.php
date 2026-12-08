<?php

declare(strict_types=1);

namespace App\Http;

use App\Pricing\CartInput;
use App\Pricing\CartItemInput;
use App\Pricing\DeliveryMethod;
use JsonException;

final class CartRequestParser
{
    private const MAX_ITEMS = 50;
    private const MAX_PROMO_CODE_LENGTH = 64;

    public static function parse(string $body): CartInput
    {
        if (trim($body) === '') {
            throw new HttpException(400, 'invalid_json', 'Тело запроса пустое. Ожидается JSON-объект.');
        }

        try {
            $data = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpException(400, 'invalid_json', 'Тело запроса не является корректным JSON.');
        }

        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new ValidationException('Тело запроса должно быть JSON-объектом.', [
                ['field' => 'body', 'message' => 'Ожидается JSON-объект.'],
            ]);
        }

        $errors = [];

        $items = self::parseItems($data, $errors);
        $customerRegistered = self::parseCustomer($data, $errors);
        $deliveryMethod = self::parseDelivery($data, $errors);
        $promoCode = self::parsePromoCode($data, $errors);

        if ($errors !== []) {
            throw new ValidationException('Запрос содержит ошибки валидации.', $errors);
        }

        return new CartInput($items, $customerRegistered, $deliveryMethod, $promoCode);
    }

    /**
     * @param list<array{field?: string, message: string}> $errors
     * @return list<CartItemInput>
     */
    private static function parseItems(array $data, array &$errors): array
    {
        if (!array_key_exists('items', $data)) {
            $errors[] = ['field' => 'items', 'message' => 'Передайте непустой массив items.'];

            return [];
        }

        $rawItems = $data['items'];

        if (!is_array($rawItems) || !array_is_list($rawItems) || $rawItems === []) {
            $errors[] = ['field' => 'items', 'message' => 'items должен быть непустым массивом.'];

            return [];
        }

        if (count($rawItems) > self::MAX_ITEMS) {
            $errors[] = [
                'field' => 'items',
                'message' => sprintf('В корзине не может быть больше %d строк.', self::MAX_ITEMS),
            ];

            return [];
        }

        $items = [];

        foreach ($rawItems as $index => $rawItem) {
            if (!is_array($rawItem) || ($rawItem !== [] && array_is_list($rawItem))) {
                $errors[] = ['field' => sprintf('items[%d]', $index), 'message' => 'Строка корзины должна быть объектом.'];
                continue;
            }

            $productId = $rawItem['product_id'] ?? null;
            $quantity = $rawItem['quantity'] ?? null;

            if (!is_string($productId) || trim($productId) === '') {
                $errors[] = [
                    'field' => sprintf('items[%d].product_id', $index),
                    'message' => 'product_id должен быть непустой строкой.',
                ];
                continue;
            }

            if (!is_int($quantity) || $quantity < 1 || $quantity > CartItemInput::MAX_QUANTITY) {
                $errors[] = [
                    'field' => sprintf('items[%d].quantity', $index),
                    'message' => sprintf('quantity должен быть целым числом от 1 до %d.', CartItemInput::MAX_QUANTITY),
                ];
                continue;
            }

            $items[] = new CartItemInput(trim($productId), $quantity);
        }

        return $items;
    }

    /**
     * @param list<array{field?: string, message: string}> $errors
     */
    private static function parseCustomer(array $data, array &$errors): bool
    {
        if (!array_key_exists('customer', $data) || $data['customer'] === null) {
            return false;
        }

        $customer = $data['customer'];

        if (!is_array($customer) || ($customer !== [] && array_is_list($customer))) {
            $errors[] = ['field' => 'customer', 'message' => 'customer должен быть объектом.'];

            return false;
        }

        if (!array_key_exists('is_registered', $customer)) {
            return false;
        }

        if (!is_bool($customer['is_registered'])) {
            $errors[] = [
                'field' => 'customer.is_registered',
                'message' => 'customer.is_registered должен быть boolean.',
            ];

            return false;
        }

        return $customer['is_registered'];
    }

    /**
     * @param list<array{field?: string, message: string}> $errors
     */
    private static function parseDelivery(array $data, array &$errors): DeliveryMethod
    {
        if (!array_key_exists('delivery', $data) || $data['delivery'] === null) {
            return DeliveryMethod::Standard;
        }

        $delivery = $data['delivery'];

        if (!is_array($delivery) || ($delivery !== [] && array_is_list($delivery))) {
            $errors[] = ['field' => 'delivery', 'message' => 'delivery должен быть объектом.'];

            return DeliveryMethod::Standard;
        }

        if (!array_key_exists('method', $delivery)) {
            return DeliveryMethod::Standard;
        }

        $method = is_string($delivery['method']) ? DeliveryMethod::tryFrom($delivery['method']) : null;

        if ($method === null) {
            $errors[] = [
                'field' => 'delivery.method',
                'message' => 'delivery.method должен быть "standard" или "express".',
            ];

            return DeliveryMethod::Standard;
        }

        return $method;
    }

    /**
     * @param list<array{field?: string, message: string}> $errors
     */
    private static function parsePromoCode(array $data, array &$errors): ?string
    {
        if (!array_key_exists('promo_code', $data) || $data['promo_code'] === null) {
            return null;
        }

        if (!is_string($data['promo_code'])) {
            $errors[] = ['field' => 'promo_code', 'message' => 'promo_code должен быть строкой.'];

            return null;
        }

        $code = trim($data['promo_code']);

        if ($code === '') {
            return null;
        }

        if (strlen($code) > self::MAX_PROMO_CODE_LENGTH) {
            $errors[] = [
                'field' => 'promo_code',
                'message' => sprintf('promo_code не может быть длиннее %d символов.', self::MAX_PROMO_CODE_LENGTH),
            ];

            return null;
        }

        return $code;
    }
}
