<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures;

final readonly class SendInvoice
{
    public function __construct(public int $order)
    {
    }
}
