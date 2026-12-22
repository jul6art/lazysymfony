<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Browser;

/**
 * An action, as the application described it.
 */
final readonly class Command
{
    public function __construct(
        public string $id,
        public string $key,
        public string $label,
        public bool $mutates,
        public bool $irreversible,
        public ?string $prompt,
    ) {
    }

    /**
     * Anything unclear is taken as an action that changes something.
     *
     * @param array<array-key, mixed> $data
     */
    public static function read(array $data): self
    {
        $text = static fn (string $name): string => \is_string($data[$name] ?? null) ? $data[$name] : '';

        return new self($text('id'), $text('key'), $text('label'), false !== ($data['mutates'] ?? null), false !== ($data['irreversible'] ?? null), \is_string($data['prompt'] ?? null) ? $data['prompt'] : null);
    }
}
