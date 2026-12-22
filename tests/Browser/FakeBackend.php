<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Browser;

use Jul6Art\LazySymfony\Command\Wire;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\Tone;
use Jul6Art\LazySymfony\Runner\Answer;
use Jul6Art\LazySymfony\Runner\Backend;
use Jul6Art\LazySymfony\Runner\Call;

/**
 * An application that answers what the test decides, when the test decides.
 */
final class FakeBackend implements Backend
{
    public string $environment = 'dev';

    public bool $slow = false;

    public ?string $broken = null;

    public string $done = 'Painted.';

    /**
     * @var list<Row>
     */
    public array $toys;

    /**
     * @var list<string>
     */
    public array $commands = [];

    public function __construct()
    {
        $actions = ['paint' => 'Paint the bear?', 'burn' => 'Burn the bear? It cannot be undone.', 'look' => 'Look?'];
        $this->toys = [
            new Row('bear', ['Bear', 'brown'], ['Name' => 'The bear', 'Note' => str_repeat('a long note ', 30)], $actions, 'phpstorm://open?file=/app/Bear.php&line=1'),
            new Row('car', ['Car', 'red'], [], [], tone: Tone::Bad),
            new Row('duck', ['Duck', 'yellow'], [], []),
        ];
    }

    /**
     * @return list<string> the actions only
     */
    public function actions(): array
    {
        return array_values(array_filter($this->commands, static fn (string $command): bool => str_contains($command, ':action')));
    }

    #[\Override]
    public function start(array $arguments, int $timeout): Call
    {
        $this->commands[] = implode(' ', $arguments);
        $backend = $this;
        $answer = fn (): Answer => match (true) {
            null !== $this->broken => Answer::error($this->broken),
            'lazysymfony:about' === $arguments[0] => new Answer('about', ['environment' => $this->environment, 'panels' => [
                ['id' => 'toys', 'title' => 'Toys', 'actions' => [
                    ['id' => 'paint', 'key' => 'p', 'label' => 'paint', 'mutates' => true, 'irreversible' => false, 'prompt' => 'Color'],
                    ['id' => 'burn', 'key' => 'b', 'label' => 'burn', 'mutates' => true, 'irreversible' => true, 'prompt' => null],
                    ['id' => 'look', 'key' => 's', 'label' => 'look', 'mutates' => false, 'irreversible' => false, 'prompt' => null],
                ]],
                ['id' => 'empty', 'title' => 'Empty', 'actions' => []],
            ]]),
            'lazysymfony:action' === $arguments[0] => new Answer('done', ['message' => $this->done]),
            default => new Answer('panel', Wire::result(new PanelResult(['Toy', 'Color'], 'empty' === end($arguments) ? [] : $this->toys, false, null))),
        };

        return new readonly class($backend, $answer) implements Call {
            /**
             * @param \Closure(): Answer $answer
             */
            public function __construct(private FakeBackend $backend, private \Closure $answer)
            {
            }

            public function answer(): ?Answer
            {
                return $this->backend->slow ? null : ($this->answer)();
            }

            public function cancel(): void
            {
            }
        };
    }
}
