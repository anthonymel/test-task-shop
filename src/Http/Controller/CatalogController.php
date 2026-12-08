<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Catalog\Catalog;
use App\Http\Presenter\CatalogPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Support\Clock;

final class CatalogController
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly Clock $clock,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        return Response::json(CatalogPresenter::toArray($this->catalog, $this->clock->now()));
    }
}
