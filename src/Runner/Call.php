<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Runner;

interface Call
{
    /**
     * Null as long as it runs. It never waits.
     */
    public function answer(): ?Answer;

    public function cancel(): void;
}
