<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Runner;

/**
 * Where the interface gets everything about the application: from another process, never from this one.
 */
interface Backend
{
    /**
     * @param list<string> $arguments
     * @param int          $timeout   in seconds
     */
    public function start(array $arguments, int $timeout): Call;
}
