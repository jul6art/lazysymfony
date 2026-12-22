<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Browser;

use Jul6Art\LazySymfony\Browser\Browser;
use Jul6Art\LazySymfony\Browser\Mode;
use Jul6Art\LazySymfony\Log\LogFile;
use Jul6Art\LazySymfony\Panel\Row;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BrowserTest extends TestCase
{
    private FakeBackend $backend;

    private Browser $browser;

    private float $now = 1000.0;

    /**
     * @var list<string>
     */
    private array $opened = [];

    private string $log;

    #[\Override]
    protected function setUp(): void
    {
        $this->log = (string) tempnam(sys_get_temp_dir(), 'lazysymfony');
        file_put_contents($this->log, "[2026-12-22T10:00:00+00:00] app.DEBUG: Small [] []\n[2026-12-22T10:00:01+00:00] app.ERROR: Big [] []\n");
        $this->backend = new FakeBackend();
        $this->browser = new Browser($this->backend, new LogFile($this->log), function (string $url): bool {
            $this->opened[] = $url;

            return true;
        });
        $this->wait();
    }

    #[\Override]
    protected function tearDown(): void
    {
        unlink($this->log);
    }

    public function testItOpensOnTheLogs(): void
    {
        self::assertSame(['Logs', 'Toys', 'Empty'], array_column($this->browser->tabs, 'title'));
        self::assertCount(2, $this->browser->rows);

        $this->press('l', 'l', 'l', 'l');
        self::assertSame(['Big'], array_map(static fn (Row $row): string => $row->cells[3], $this->browser->rows));
    }

    public function testTheSelectionFollowsItsRow(): void
    {
        $this->press('tab', 'down');
        self::assertSame('car', $this->browser->row?->id);

        array_unshift($this->backend->toys, new Row('ant', ['Ant', 'black'], [], []));
        $this->wait();
        self::assertSame('car', $this->browser->row?->id);

        // Gone: the one that took its place.
        $this->backend->toys = array_values(array_filter($this->backend->toys, static fn (Row $row): bool => 'car' !== $row->id));
        $this->wait();
        self::assertSame('duck', $this->browser->row?->id);
    }

    public function testOnTheFirstRowTheNewestIsFollowed(): void
    {
        $this->press('tab');
        array_unshift($this->backend->toys, new Row('ant', ['Ant', 'black'], [], []));
        $this->wait();

        self::assertSame('ant', $this->browser->row?->id);
    }

    public function testEachLetterOfASearchCountsAtOnce(): void
    {
        $this->press('tab', '/', 'R', 'E');
        self::assertSame(['Car'], array_map(static fn (Row $row): string => $row->cells[0], $this->browser->rows));

        // Letters are letters while searching.
        $this->press('q', 'backspace', 'enter');
        self::assertFalse($this->browser->finished);
        $this->wait();
        self::assertStringContainsString('--search=RE', end($this->backend->commands) ?: '');

        $this->press('escape');
        self::assertCount(3, $this->browser->rows);
    }

    public function testAnActionAsksThenRuns(): void
    {
        $this->press('tab', 'p');
        self::assertSame(Mode::Prompt, $this->browser->mode);
        $this->press('r', 'e', 'd', 'enter');
        self::assertSame("Paint the bear?\nNew value: red", $this->browser->question);
        self::assertSame([], $this->backend->actions());

        $this->press('y');
        self::assertSame(['lazysymfony:action --json --input=red --yes --no-interaction --no-ansi -- toys paint bear'], $this->backend->actions());
        self::assertSame('Painted.', $this->browser->message);
    }

    /**
     * @param list<string> $keys
     */
    #[DataProvider('provideWaysToSayNo')]
    public function testAnythingButYesChangesNothing(array $keys): void
    {
        $this->press('tab', ...$keys);
        $this->wait();

        self::assertSame([], $this->backend->actions());
        self::assertNotSame(Mode::Confirm, $this->browser->mode);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function provideWaysToSayNo(): iterable
    {
        yield 'n' => [['p', 'enter', 'n']];
        yield 'enter' => [['p', 'enter', 'enter']];
        yield 'escape' => [['p', 'enter', 'escape']];
        yield 'escape before the question' => [['p', 'escape']];
        yield 'y is not enough for what cannot be undone' => [['b', 'y', 'enter']];
        yield 'nor another id' => [['b', 'c', 'a', 'r', 'enter']];
        yield 'on a row that does not offer it' => [['down', 'b']];
        yield 'pasted text is not an answer' => [['p', 'enter', "\0y"]];
    }

    public function testWhatCannotBeUndoneAsksForItsId(): void
    {
        $this->press('tab', 'b', 'b', 'e', 'a', 'r', 'enter');

        self::assertCount(1, $this->backend->actions());
    }

    public function testOutsideOfDevNothingIsEvenAsked(): void
    {
        $this->backend->environment = 'prod';
        $this->browser = new Browser($this->backend, new LogFile($this->log), static fn (): bool => true);
        $this->wait();
        $this->press('tab', 'p');

        self::assertStringContainsString('needs "dev"', $this->browser->message);
        self::assertSame([], $this->backend->actions());
    }

    public function testABrokenApplicationKeepsTheRowsAndItsErrorThenComesBack(): void
    {
        $this->press('tab');
        $this->backend->broken = 'Parse error in Kernel.php';
        $this->wait();

        self::assertSame('Parse error in Kernel.php', $this->browser->tab->error);
        self::assertCount(3, $this->browser->rows);
        $this->press('!');
        self::assertSame('Parse error in Kernel.php', $this->browser->message);
        $this->press('escape', 'shift+tab');
        self::assertCount(2, $this->browser->rows);

        $this->press('tab');
        $this->backend->broken = null;
        $this->wait();
        self::assertNull($this->browser->tab->error);
    }

    public function testASlowApplicationBlocksNothing(): void
    {
        $this->press('tab');
        $this->backend->slow = true;
        $this->wait();
        $started = \count($this->backend->commands);
        $this->press('down', 'shift+tab', 'down');

        self::assertSame('Small', $this->browser->row?->cells[3]);
        // One at a time.
        $this->wait();
        self::assertCount($started, $this->backend->commands);
    }

    public function testLeavingInTheMiddleOfAnActionIsAskedTwice(): void
    {
        $this->backend->slow = false;
        $this->press('tab');
        $this->backend->slow = true;
        $this->press('b', 'b', 'e', 'a', 'r', 'enter', 'escape', 'q');
        self::assertFalse($this->browser->finished);

        $this->press('ctrl+c');
        self::assertFalse($this->browser->finished);
        $this->press('ctrl+c');
        self::assertTrue($this->browser->finished);
    }

    public function testTheSourceIsOpened(): void
    {
        $this->press('tab', 'enter', 'o');

        self::assertSame(['phpstorm://open?file=/app/Bear.php&line=1'], $this->opened);
    }

    #[DataProvider('provideModes')]
    public function testControlCLeavesFromEverywhere(string ...$keys): void
    {
        $this->press('tab', ...$keys);
        $this->press('ctrl+c');

        self::assertTrue($this->browser->finished);
    }

    /**
     * @return iterable<string, list<string>>
     */
    public static function provideModes(): iterable
    {
        yield 'rows' => [];
        yield 'detail' => ['enter'];
        yield 'help' => ['?'];
        yield 'search' => ['/', 'a'];
        yield 'prompt' => ['p'];
        yield 'confirm' => ['p', 'enter'];
    }

    private function press(string ...$keys): void
    {
        foreach ($keys as $key) {
            $this->browser->key($key);
            $this->browser->tick($this->now);
            $this->browser->tick($this->now);
        }
    }

    private function wait(): void
    {
        for ($i = 0; $i < 6; ++$i) {
            ++$this->now;
            $this->browser->tick($this->now);
        }
    }
}
