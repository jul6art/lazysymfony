<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

final readonly class Row
{
    /**
     * @param string                $id      names the row for an action, and keeps the selection when the rows change
     * @param list<string>          $cells
     * @param array<string, string> $detail  what Enter shows, by label
     * @param array<string, string> $actions the actions that apply to this row, by id, with the question to confirm:
     *                                       it names the object and the effect. Empty for an action that changes nothing
     * @param string|null           $link    a URL that "o" opens, for example the source in the editor
     */
    public function __construct(
        public string $id,
        public array $cells,
        public array $detail = [],
        public array $actions = [],
        public ?string $link = null,
        public Tone $tone = Tone::Normal,
    ) {
    }
}
