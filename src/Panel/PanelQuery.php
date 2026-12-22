<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

final readonly class PanelQuery
{
    public const int LIMIT = 300;

    /**
     * @var list<string> the words of the search, in lower case
     */
    public array $words;

    /**
     * @param int<1, max> $limit
     */
    public function __construct(
        public string $search = '',
        public int $limit = self::LIMIT,
    ) {
        $this->words = array_values(array_filter(explode(' ', mb_strtolower($search)), static fn (string $word): bool => '' !== $word));
    }

    /**
     * Whether each word of the search is somewhere in these texts.
     */
    public function matches(string ...$texts): bool
    {
        $text = mb_strtolower(implode(' ', $texts));

        return array_all($this->words, static fn (string $word): bool => str_contains($text, $word));
    }
}
