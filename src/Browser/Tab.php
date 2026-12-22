<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Browser;

use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;

/**
 * What is known of a panel, and where the user is in it.
 */
final class Tab
{
    public ?PanelResult $result = null;

    /**
     * Why the last refresh failed. The rows are then those of before.
     */
    public ?string $error = null;

    public string $search = '';

    private ?string $selected = null;

    private int $index = 0;

    /**
     * @param list<Command> $commands
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly array $commands = [],
    ) {
    }

    /**
     * @param (\Closure(Row): bool)|null $filter
     *
     * @return list<Row>
     */
    public function rows(?\Closure $filter = null): array
    {
        // The application searches too. Doing it here as well makes each letter count at once.
        $query = new PanelQuery($this->search);

        return array_values(array_filter($this->result->rows ?? [], static fn (Row $row): bool => $query->matches(...$row->cells) && (!$filter instanceof \Closure || $filter($row))));
    }

    /**
     * The same row as before if it is still there, else the one that took its place.
     *
     * @param list<Row> $rows
     */
    public function index(array $rows): int
    {
        // Its place is remembered as it moves, for the day it goes away.
        $this->index = array_find_key($rows, fn (Row $row): bool => $row->id === $this->selected) ?? $this->index;

        return max(0, min($this->index, \count($rows) - 1));
    }

    /**
     * @param list<Row> $rows
     */
    public function select(array $rows, int $index): void
    {
        $this->index = max(0, min($index, \count($rows) - 1));
        // On the first row, stay on the first row: that is where the new ones arrive.
        $this->selected = 0 === $this->index ? null : $rows[$this->index]->id;
    }
}
