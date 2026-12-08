<?php

declare(strict_types=1);

namespace App\Http;

final class ValidationException extends HttpException
{
    /**
     * @param list<array{field?: string, message: string}> $details
     */
    public function __construct(string $message, array $details = [])
    {
        parent::__construct(422, 'validation_error', $message, $details);
    }
}
