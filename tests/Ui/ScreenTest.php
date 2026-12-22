<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Ui;

use Jul6Art\LazySymfony\Browser\Browser;
use Jul6Art\LazySymfony\Log\LogFile;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Tests\Browser\FakeBackend;
use Jul6Art\LazySymfony\Ui\LinkOpener;
use Jul6Art\LazySymfony\Ui\Painter;
use Jul6Art\LazySymfony\Ui\Screen;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Tui\Ansi\AnsiUtils;
use Symfony\Component\Tui\Terminal\ScreenBuffer;
use Symfony\Component\Tui\Terminal\VirtualTerminal;

final class ScreenTest extends TestCase
{
    private FakeBackend $backend;

    #[\Override]
    protected function setUp(): void
    {
        $this->backend = new FakeBackend();
    }

    /**
     * The whole screen, as a user sees it. Run with UPDATE_SCREENS=1 to accept a change, then read the difference.
     *
     * @param list<string> $keys
     */
    #[DataProvider('provideScreens')]
    public function testTheScreen(string $name, array $keys, int $columns): void
    {
        $screen = self::see($this->play($keys, $columns), $columns);

        $file = __DIR__.'/screens/'.$name.'-'.$columns.'.txt';
        if ('' !== (string) getenv('UPDATE_SCREENS')) {
            file_put_contents($file, $screen."\n");
        }
        self::assertStringEqualsFile($file, $screen."\n");
    }

    /**
     * @return iterable<string, array{string, list<string>, int}>
     */
    public static function provideScreens(): iterable
    {
        foreach (['logs' => [], 'rows' => ["\t"], 'detail' => ["\t", "\r"], 'help' => ["\t", '?'], 'search' => ["\t", '/', 're'], 'confirm' => ["\t", 'p', 'red', "\r"], 'irreversible' => ["\t", 'b', 'be'], 'done' => ["\t", 'p', "\r", 'y'], 'empty' => ['3']] as $name => $keys) {
            foreach ([80, 160] as $columns) {
                yield $name.' at '.$columns => [$name, $keys, $columns];
            }
        }
    }

    /**
     * A log may contain anything: it must not move the cursor, nor go past the edge.
     */
    public function testWhatTheApplicationWroteNeverDrivesTheTerminal(): void
    {
        $this->backend->toys = [new Row("x\x1b[2J", ["\x1b[2J\x1b]0;owned\x07Bad\u{9b}31m\r\n\t", str_repeat('日本語', 40)], ['Note' => "\x1b[31mred\x07"], [])];
        $output = $this->play(["\t", "\r"], 60);

        self::assertStringNotContainsString('owned'."\x07", $output);
        self::assertStringNotContainsString("\x1b[31mred", $output);
        foreach (explode("\n", self::see($this->play(["\t"], 60), 60)) as $line) {
            self::assertLessThanOrEqual(60, AnsiUtils::visibleWidth($line));
        }
    }

    public function testATinyTerminal(): void
    {
        $browser = $this->browser();
        for ($now = 0; $now < 6; ++$now) {
            $browser->tick($now * 10.0);
        }
        foreach ([1, 3, 7, 8] as $height) {
            self::assertLessThanOrEqual($height, \count(new Painter()->paint($browser, 20, $height)));
        }
    }

    public function testWithoutColorsNothingIsLost(): void
    {
        $browser = $this->browser();
        $browser->tick(0.0);
        $lines = implode("\n", new Painter(false)->paint($browser, 80, 12));

        self::assertDoesNotMatchRegularExpression('/\x1b\[(3|9)/', $lines);
    }

    #[DataProvider('provideLinks')]
    public function testOnlyAUrlIsOpened(string $url, bool $opened): void
    {
        self::assertSame($opened ? ['open', $url] : null, LinkOpener::command($url, 'Darwin'));
    }

    /**
     * @return iterable<array{string, bool}>
     */
    public static function provideLinks(): iterable
    {
        yield ['phpstorm://open?file=/app/src/Kernel.php&line=3', true];
        yield ['vscode://file//app/src/Kernel.php:3', true];
        yield ['-a Calculator', false];
        yield ['/bin/sh', false];
        yield ["https://example.org\nrm", false];
    }

    /**
     * @param list<string> $keys what the terminal sends
     *
     * @return string what it receives
     */
    private function play(array $keys, int $columns): string
    {
        $terminal = new VirtualTerminal($columns, 14);
        $screen = new Screen($this->browser(), terminal: $terminal);
        $screen->tui->start();
        $settle = static function () use ($screen): void {
            for ($i = 0; $i < 8; ++$i) {
                $screen->tui->tick();
                usleep(1000);
            }
        };
        $settle();
        foreach ($keys as $key) {
            $terminal->simulateInput($key);
            $settle();
        }
        $output = $terminal->getOutput();
        $screen->tui->stop();

        return $output;
    }

    private function browser(): Browser
    {
        return new Browser($this->backend, new LogFile(__DIR__.'/screens/dev.log'), static fn (): bool => true);
    }

    private static function see(string $output, int $columns): string
    {
        $buffer = new ScreenBuffer($columns, 14);
        $buffer->write($output);

        return implode("\n", array_map(rtrim(...), explode("\n", $buffer->getScreen())));
    }
}
