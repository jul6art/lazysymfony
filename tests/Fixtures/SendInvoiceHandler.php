<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SendInvoiceHandler
{
    public static bool $works = false;

    public function __invoke(SendInvoice $message): void
    {
        if (!self::$works) {
            throw new \RuntimeException('Mailer unreachable for '.$message->order.', password=hunter2');
        }
    }
}
