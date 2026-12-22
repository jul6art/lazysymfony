<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures;

use Jul6Art\LazySymfony\Panel\Action;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;

/**
 * What another bundle would write: three actions, one of each kind.
 */
final class ToyPanel implements PanelInterface
{
    /**
     * @var list<string>
     */
    public static array $done = [];

    #[\Override]
    public static function id(): string
    {
        return 'toys';
    }

    #[\Override]
    public function title(): string
    {
        return 'Toys';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        $actions = ['paint' => 'Paint it?', 'look' => 'Look?', 'burn' => 'Burn it?'];

        return PanelResult::of($query, ['Toy', 'Note'], [
            new Row('bear', ['Bear', 'password=hunter2'], ['Url' => 'mysql://root:hunter2@db/toys'], $actions),
            new Row('car', ['Car', ''], [], []),
        ]);
    }

    #[\Override]
    public function actions(): array
    {
        return [
            new Action('paint', 'p', 'paint', self::did('painted'), prompt: 'Color'),
            new Action('look', 's', 'look', self::did('seen'), mutates: false),
            new Action('burn', 'b', 'burn', self::did('burnt'), irreversible: true),
        ];
    }

    /**
     * @return \Closure(string, string): string
     */
    private static function did(string $what): \Closure
    {
        return static function (string $row, string $input) use ($what): string {
            self::$done[] = trim($what.' '.$row.' '.$input);

            return trim('The '.$row.' is '.$what.' '.$input).' token=hunter2';
        };
    }
}
