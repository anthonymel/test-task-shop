<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Http\CartRequestParser;
use App\Http\Presenter\CartPresenter;
use App\Http\Request;
use App\Http\Response;
use App\Pricing\CartCalculator;

final class CartController
{
    public function __construct(private readonly CartCalculator $calculator)
    {
    }

    public function __invoke(Request $request): Response
    {
        $input = CartRequestParser::parse($request->body);
        $cart = $this->calculator->calculate($input);

        return Response::json(CartPresenter::toArray($cart));
    }
}
