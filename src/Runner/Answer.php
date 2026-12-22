<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Runner;

final readonly class Answer
{
    /**
     * @param string                  $kind about, panel, done or error
     * @param array<array-key, mixed> $data
     */
    public function __construct(
        public string $kind,
        public array $data,
    ) {
    }

    public static function error(string $message): self
    {
        return new self('error', ['message' => $message]);
    }

    public function message(): string
    {
        return \is_string($this->data['message'] ?? null) ? $this->data['message'] : '';
    }
}
