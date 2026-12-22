<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Runner;

use Jul6Art\LazySymfony\Runner\Answer;
use Jul6Art\LazySymfony\Runner\Call;
use Jul6Art\LazySymfony\Runner\ConsoleBackend;
use PHPUnit\Framework\TestCase;

final class ConsoleBackendTest extends TestCase
{
    public function testTheAnswerIsFoundInTheMiddleOfNoise(): void
    {
        $answer = self::run_('echo "Deprecated: old\n{\"lazysymfony\":\"panel\",\"rows\":[]}\nbye\n";');

        self::assertSame('panel', $answer->kind);
    }

    public function testABrokenApplicationIsAnAnswerWithoutItsCredentials(): void
    {
        $answer = self::run_('fwrite(STDERR, "Parse error, DATABASE_URL=mysql://root:hunter2@db/app"); exit(255);');

        self::assertSame('error', $answer->kind);
        self::assertStringContainsString('The application does not start. Parse error', $answer->message());
        self::assertStringNotContainsString('hunter2', $answer->message());
    }

    public function testABundleThatIsNotEnabled(): void
    {
        self::assertStringContainsString('enable LazySymfonyBundle', self::run_('fwrite(STDERR, "There are no commands defined in the \"lazysymfony\" namespace."); exit(1);')->message());
    }

    public function testASlowConsoleIsStopped(): void
    {
        $start = microtime(true);
        self::assertStringContainsString('no answer in 1 seconds', self::run_('sleep(20);')->message());
        self::assertLessThan(10, microtime(true) - $start);
    }

    public function testStartingNeverWaits(): void
    {
        $start = microtime(true);
        $call = new ConsoleBackend(sys_get_temp_dir(), [\PHP_BINARY, '-r', 'sleep(20);'])->start([], 30);

        self::assertNull($call->answer());
        self::assertLessThan(2, microtime(true) - $start);
        $call->cancel();
    }

    public function testAConsoleThatDoesNotExist(): void
    {
        $call = new ConsoleBackend(sys_get_temp_dir().'/nowhere')->start([], 5);

        self::assertStringContainsString('could not be started', $call->answer()?->message() ?? '');
    }

    /**
     * What is typed is never given to a shell.
     */
    public function testAnArgumentIsNeverInterpreted(): void
    {
        $call = new ConsoleBackend(sys_get_temp_dir(), [\PHP_BINARY, '-r', 'echo json_encode(["lazysymfony" => "done", "message" => $argv[1]]);', '--'])->start(['$(whoami); `id` && "x"'], 5);

        self::assertSame('$(whoami); `id` && "x"', self::wait($call)->message());
    }

    public function testTheConsoleOption(): void
    {
        self::assertSame(['docker', 'compose', 'exec', '-T', 'php', '/my app/bin/console'], ConsoleBackend::split('docker compose  exec -T php "/my app/bin/console"'));

        $this->expectException(\InvalidArgumentException::class);
        ConsoleBackend::split('  ');
    }

    private static function run_(string $code): Answer
    {
        return self::wait(new ConsoleBackend(sys_get_temp_dir(), [\PHP_BINARY, '-r', $code])->start([], 1));
    }

    private static function wait(Call $call): Answer
    {
        while (!($answer = $call->answer()) instanceof Answer) {
            usleep(10_000);
        }

        return $answer;
    }
}
