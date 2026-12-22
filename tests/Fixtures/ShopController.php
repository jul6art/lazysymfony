<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures;

use Symfony\Component\HttpFoundation\Response;

final class ShopController
{
    public function show(int $id): Response
    {
        return new Response('Order '.$id, $id > 100 ? 404 : 200);
    }

    public function fail(): never
    {
        throw new \RuntimeException('The payment gateway said no');
    }
}
