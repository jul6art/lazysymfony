<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Log;

use Jul6Art\LazySymfony\Log\LogFile;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Tone;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class LogFileTest extends TestCase
{
    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/lazysymfony-log-'.bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    #[\Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
    }

    public function testTheLatestIsFirstAndNothingIsReadTwice(): void
    {
        $this->write('dev.log', "[2026-12-22T10:00:00.000000+00:00] app.INFO: One [] []\n[2026-12-22T10:00:01.000000+00:00] app.ERROR: Two {\"password\":\"hunter2\"} []\n#0 trace\n");
        $log = $this->log();

        $rows = self::read($log)->rows;
        self::assertSame(['10:00:01', 'ERROR', 'app'], \array_slice($rows[0]->cells, 0, 3));
        self::assertSame(Tone::Bad, $rows[0]->tone);
        self::assertStringContainsString('#0 trace', $rows[0]->detail['Message']);
        self::assertStringNotContainsString('hunter2', serialize($rows));
        self::assertSame(['10:00:00', 'INFO', 'app', 'One'], $rows[1]->cells);
        self::assertNull($log->read());

        $this->write('dev.log', "[2026-12-22T10:00:02.000000+00:00] app.INFO: Three [] []\n", \FILE_APPEND);
        self::assertSame('Three', self::read($log)->rows[0]->cells[3]);
        // The user stays on the row that was selected.
        self::assertSame($rows[0]->id, self::read($this->log())->rows[1]->id);
    }

    public function testJson(): void
    {
        $this->write('dev.log', '{"message":"Paid","context":{"order":12},"level":200,"level_name":"INFO","channel":"shop","datetime":"2026-12-22T10:00:00.000000+00:00","extra":{}}'."\n");

        self::assertSame(['10:00:00', 'INFO', 'shop', 'Paid {"order":12}'], self::read($this->log())->rows[0]->cells);
    }

    public function testRotation(): void
    {
        $this->write('dev-2026-12-21.log', "[2026-12-21T10:00:00+00:00] app.INFO: Yesterday [] []\n");
        touch($this->directory.'/dev-2026-12-21.log', time() - 86400);
        $log = $this->log();
        self::assertSame('Yesterday', self::read($log)->rows[0]->cells[3]);

        $this->write('dev-2026-12-22.log', "[2026-12-22T10:00:00+00:00] app.INFO: Today [] []\n");
        self::assertSame('Today', self::read($log)->rows[0]->cells[3]);
    }

    public function testNoLogYet(): void
    {
        self::assertStringContainsString('--log', (string) self::read($this->log())->notice);
    }

    public function testAHugeLogIsNotLoadedInMemory(): void
    {
        // A sparse file: a gigabyte that takes no room.
        $stream = fopen($this->directory.'/dev.log', 'w');
        self::assertIsResource($stream);
        fseek($stream, 1024 ** 3);
        fwrite($stream, "\n[2026-12-22T10:00:00+00:00] app.INFO: The end [] []\n");
        fclose($stream);

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $result = self::read($this->log());

        self::assertSame('The end', $result->rows[0]->cells[3]);
        self::assertLessThan(16 * 1024 ** 2, memory_get_peak_usage() - $before);
    }

    private function write(string $file, string $text, int $flags = 0): void
    {
        file_put_contents($this->directory.'/'.$file, $text, $flags);
    }

    private function log(): LogFile
    {
        return new LogFile($this->directory.'/dev{,-*}.log');
    }

    private static function read(LogFile $log): PanelResult
    {
        $result = $log->read();
        self::assertInstanceOf(PanelResult::class, $result);

        return $result;
    }
}
