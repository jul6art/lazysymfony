<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Runner;

final readonly class FailedCall implements Call
{
    public function __construct(private string $message)
    {
    }

    #[\Override]
    public function answer(): Answer
    {
        return Answer::error($this->message);
    }

    #[\Override]
    public function cancel(): void
    {
    }
}
