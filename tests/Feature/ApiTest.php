<?php

declare(strict_types=1);

namespace App\Tests\Feature;

use App\Http\Kernel;
use App\Http\KernelFactory;
use App\Http\Request;
use App\Http\Response;
use App\Tests\Support\CatalogFixtures;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase
{
    public function testHealthEndpoint(): void
    {
        $response = $this->request('GET', '/api/health');
        $data = $this->decode($response);

        self::assertSame(200, $response->status);
        self::assertSame('ok', $data['status']);
    }

    public function testCatalogEndpointReturnsProductsWithoutPromoCodes(): void
    {
        $response = $this->request('GET', '/api/catalog');
        $data = $this->decode($response);

        self::assertSame(200, $response->status);
        self::assertArrayNotHasKey('promo_codes', $data);
        self::assertCount(6, $data['products']);
        self::assertSame(5, $data['loyalty_percent']);
        self::assertSame(2000, $data['delivery']['free_from']);
        self::assertSame(2000, $data['gift']['threshold']);

        $bcaa = null;

        foreach ($data['products'] as $product) {
            if ($product['id'] === 'p2') {
                $bcaa = $product;
            }
        }

        self::assertNotNull($bcaa);
        self::assertSame(20, $bcaa['active_promotion']['percent']);
        self::assertSame(25, $bcaa['max_discount_percent']);
    }

    public function testCalculateReturnsFullBreakdown(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'items' => [['product_id' => 'p1', 'quantity' => 2]],
            'customer' => ['is_registered' => true],
            'delivery' => ['method' => 'standard'],
        ]);
        $data = $this->decode($response);

        self::assertSame(200, $response->status);
        self::assertSame('RUB', $data['currency']);
        self::assertSame(5, $data['customer']['loyalty_percent']);
        self::assertSame(15, $data['items'][0]['discount_percent']);
        self::assertSame(300, $data['items'][0]['discount_total']);
        self::assertSame(1700, $data['items'][0]['total']);
        self::assertSame(2000, $data['totals']['items_base']);
        self::assertSame(300, $data['totals']['items_discount']);
        self::assertSame(1700, $data['totals']['items_total']);
        self::assertSame(0, $data['totals']['promo_discount']);
        self::assertSame(490, $data['totals']['delivery']);
        self::assertSame(2190, $data['totals']['grand_total']);
        self::assertNull($data['promo_code']);
        self::assertNull($data['gift']);
        self::assertCount(1, $data['payments']);
        self::assertSame('llc', $data['payments'][0]['legal_entity_id']);
        self::assertSame(2190, $data['payments'][0]['amount']);
    }

    public function testCalculateAppliesPromoCodeAndGift(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'items' => [['product_id' => 'p1', 'quantity' => 3]],
            'customer' => ['is_registered' => true],
            'promo_code' => 'ten',
            'delivery' => ['method' => 'standard'],
        ]);
        $data = $this->decode($response);

        self::assertSame(200, $response->status);
        self::assertSame('TEN', $data['promo_code']['code']);
        self::assertSame(255, $data['promo_code']['discount']);
        self::assertTrue($data['delivery']['is_free']);
        self::assertSame(0, $data['delivery']['price']);
        self::assertNotNull($data['gift']);
        self::assertSame('gift', $data['gift']['product_id']);
        self::assertTrue($data['items'][1]['is_gift']);
    }

    public function testMalformedJsonReturns400(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', '{not-json');
        $data = $this->decode($response);

        self::assertSame(400, $response->status);
        self::assertSame('invalid_json', $data['error']['code']);
    }

    public function testEmptyBodyReturns400(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', '');
        $data = $this->decode($response);

        self::assertSame(400, $response->status);
        self::assertSame('invalid_json', $data['error']['code']);
    }

    public function testEmptyItemsReturnValidationError(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', ['items' => []]);
        $data = $this->decode($response);

        self::assertSame(422, $response->status);
        self::assertSame('validation_error', $data['error']['code']);
        self::assertSame('items', $data['error']['details'][0]['field']);
    }

    public function testInvalidQuantityReturnsValidationError(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'items' => [['product_id' => 'p1', 'quantity' => 0]],
        ]);
        $data = $this->decode($response);

        self::assertSame(422, $response->status);
        self::assertSame('validation_error', $data['error']['code']);
        self::assertSame('items[0].quantity', $data['error']['details'][0]['field']);
    }

    public function testNonObjectBodyReturnsValidationError(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', '[1,2,3]');
        $data = $this->decode($response);

        self::assertSame(422, $response->status);
        self::assertSame('validation_error', $data['error']['code']);
        self::assertSame('body', $data['error']['details'][0]['field']);
    }

    public function testUnknownProductReturns422(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'items' => [['product_id' => 'missing', 'quantity' => 1]],
        ]);
        $data = $this->decode($response);

        self::assertSame(422, $response->status);
        self::assertSame('unknown_product', $data['error']['code']);
    }

    public function testExpiredPromoCodeReturns422(): void
    {
        $response = $this->request('POST', '/api/cart/calculate', [
            'items' => [['product_id' => 'p1', 'quantity' => 1]],
            'promo_code' => 'OLD',
        ]);
        $data = $this->decode($response);

        self::assertSame(422, $response->status);
        self::assertSame('promo_code_not_active', $data['error']['code']);
    }

    public function testUnknownRouteReturns404(): void
    {
        $response = $this->request('GET', '/api/unknown');
        $data = $this->decode($response);

        self::assertSame(404, $response->status);
        self::assertSame('not_found', $data['error']['code']);
    }

    public function testWrongMethodReturns405(): void
    {
        $response = $this->request('GET', '/api/cart/calculate');
        $data = $this->decode($response);

        self::assertSame(405, $response->status);
        self::assertSame('method_not_allowed', $data['error']['code']);
    }

    private function request(string $method, string $path, string|array|null $body = null): Response
    {
        if (is_array($body)) {
            $body = json_encode($body, JSON_THROW_ON_ERROR);
        }

        return $this->kernel()->handle(Request::create($method, $path, (string) ($body ?? '')));
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        /** @var array<string, mixed> $data */
        $data = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);

        return $data;
    }

    private function kernel(): Kernel
    {
        return KernelFactory::create(CatalogFixtures::standard(), CatalogFixtures::clock(), true);
    }
}
