<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

final readonly class PanelResult
{
    /**
     * @param list<string> $columns   the titles, one per cell of a row
     * @param list<Row>    $rows
     * @param bool         $truncated whether some rows were left out
     * @param string|null  $notice    a sentence under the rows: why there are none, what is missing
     */
    public function __construct(
        public array $columns,
        public array $rows,
        public bool $truncated = false,
        public ?string $notice = null,
    ) {
    }

    /**
     * Keeps what the search asks for, and no more than the limit.
     *
     * @param list<string>  $columns
     * @param iterable<Row> $rows
     */
    public static function of(PanelQuery $query, array $columns, iterable $rows, ?string $notice = null): self
    {
        $kept = [];
        foreach ($rows as $row) {
            if (!$query->matches(...$row->cells)) {
                continue;
            }
            if (\count($kept) === $query->limit) {
                return new self($columns, $kept, true, $notice);
            }
            $kept[] = $row;
        }

        return new self($columns, $kept, false, $notice);
    }
}
