<?php

declare(strict_types=1);

namespace App\Http;

use App\Pricing\PricingException;
use Throwable;

final class Kernel
{
    public function __construct(
        private readonly Router $router,
        private readonly bool $debug = false,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            $handler = $this->router->match($request->method, $request->path);

            return $handler($request);
        } catch (HttpException $exception) {
            return $this->error(
                $exception->status,
                $exception->errorCode,
                $exception->getMessage(),
                $exception->details,
            );
        } catch (PricingException $exception) {
            return $this->error(422, $exception->errorCode, $exception->getMessage(), $exception->details);
        } catch (Throwable $exception) {
            error_log((string) $exception);

            return $this->error(
                500,
                'internal_error',
                $this->debug ? $exception->getMessage() : 'Внутренняя ошибка сервера.',
            );
        }
    }

    /**
     * @param list<array{field?: string, message: string}> $details
     */
    private function error(int $status, string $code, string $message, array $details = []): Response
    {
        $payload = ['error' => ['code' => $code, 'message' => $message]];

        if ($details !== []) {
            $payload['error']['details'] = $details;
        }

        return Response::json($payload, $status);
    }
}
