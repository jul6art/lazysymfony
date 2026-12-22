<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Command;

use Jul6Art\LazySymfony\Tests\Fixtures\TestKernel;
use Jul6Art\LazySymfony\Tests\Fixtures\ToyPanel;
use Jul6Art\LazySymfony\Tests\KernelCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class CommandsTest extends KernelCase
{
    #[\Override]
    protected function setUp(): void
    {
        ToyPanel::$done = [];
    }

    public function testAboutForAProgram(): void
    {
        $about = $this->json('lazysymfony:about');

        self::assertSame('dev', $about['environment'] ?? null);
        self::assertStringContainsString('{"id":"burn","key":"b","label":"burn","mutates":true,"irreversible":true,"prompt":null}', json_encode($about, \JSON_THROW_ON_ERROR));
    }

    public function testAboutForAHuman(): void
    {
        $said = $this->console($this->boot(), 'lazysymfony:about')->getDisplay();

        self::assertStringContainsString('Toys', $said);
        self::assertStringContainsString('not_registered', $said);
    }

    public function testCredentialsNeverLeaveAPanel(): void
    {
        self::assertStringNotContainsString('hunter2', $this->console($this->boot(), 'lazysymfony:panel', ['panel' => 'toys', '--json' => true])->getDisplay());
        self::assertStringNotContainsString('hunter2', $this->console($this->boot(), 'lazysymfony:panel', ['panel' => 'toys'])->getDisplay());
        self::assertStringNotContainsString('hunter2', $this->act('look', yes: false)[1]);
    }

    public function testReadingAPanelLeavesNoTraceInTheLog(): void
    {
        $kernel = $this->boot(new TestKernel(true, monolog: true));
        $log = $kernel->getLogDir().'/dev.log';
        $this->console($kernel, 'lazysymfony:panel', ['panel' => 'migrations']);
        self::assertStringNotContainsString('Executing', (string) @file_get_contents($log));

        // The same reading, by a command of the application.
        $this->console($this->boot($other = new TestKernel(true, monolog: true)), 'doctrine:migrations:status');
        self::assertStringContainsString('Executing', (string) file_get_contents($other->getLogDir().'/dev.log'));
    }

    public function testAnUnknownPanelIsAnAnswer(): void
    {
        self::assertSame('error', $this->json('lazysymfony:panel', ['panel' => 'nope'])['lazysymfony'] ?? null);
    }

    public function testAnActionRuns(): void
    {
        self::assertSame(0, $this->act('paint', input: 'blue')[0]);
        self::assertSame(['painted bear blue'], ToyPanel::$done);
    }

    #[DataProvider('provideRefusals')]
    public function testAnActionIsRefused(string $why, string $environment, string $action, string $row, bool $yes): void
    {
        [$code, $said] = $this->act($action, $row, $yes, $environment);

        self::assertSame(1, $code);
        self::assertStringContainsString($why, $said);
        self::assertSame([], ToyPanel::$done);
    }

    /**
     * @return iterable<string, array{string, string, string, string, bool}>
     */
    public static function provideRefusals(): iterable
    {
        yield 'outside of dev, even confirmed' => ['needs "dev"', 'test', 'paint', 'bear', true];
        yield 'in production' => ['needs "dev"', 'prod', 'burn', 'bear', true];
        yield 'not confirmed' => ['', 'dev', 'paint', 'bear', false];
        yield 'on a row that does not offer it' => ['does not apply', 'dev', 'paint', 'car', true];
        yield 'on a row that is gone' => ['does not apply', 'dev', 'paint', 'ghost', true];
        yield 'unknown' => ['has no action', 'dev', 'nope', 'bear', true];
    }

    public function testWhatChangesNothingRunsEverywhere(): void
    {
        self::assertSame(0, $this->act('look', yes: false, environment: 'prod')[0]);
    }

    /**
     * @return array{int, string}
     */
    private function act(string $action, string $row = 'bear', bool $yes = true, string $environment = 'dev', string $input = ''): array
    {
        $tester = $this->console($this->boot(new TestKernel(environment: $environment)), 'lazysymfony:action', ['panel' => 'toys', 'action' => $action, 'row' => $row, '--input' => $input, '--yes' => $yes]);

        return [$tester->getStatusCode(), $tester->getDisplay()];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<array-key, mixed>
     */
    private function json(string $command, array $input = []): array
    {
        $answer = json_decode($this->console($this->boot(), $command, $input + ['--json' => true])->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($answer);

        return $answer;
    }
}
