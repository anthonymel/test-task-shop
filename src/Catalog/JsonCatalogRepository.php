<?php

declare(strict_types=1);

namespace App\Catalog;

use JsonException;
use RuntimeException;

final class JsonCatalogRepository
{
    public function __construct(private readonly string $path)
    {
    }

    public function load(): Catalog
    {
        $raw = @file_get_contents($this->path);

        if ($raw === false) {
            throw new RuntimeException(sprintf('Catalog file "%s" cannot be read.', $this->path));
        }

        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException(
                sprintf('Catalog file "%s" contains invalid JSON: %s', $this->path, $exception->getMessage()),
                0,
                $exception,
            );
        }

        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new RuntimeException(sprintf('Catalog file "%s" must contain a JSON object.', $this->path));
        }

        return Catalog::fromArray($data);
    }
}
