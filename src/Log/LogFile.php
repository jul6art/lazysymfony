<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Log;

use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\Tone;
use Jul6Art\LazySymfony\Security\Redactor;

/**
 * The end of the log, read here and not by the application: it is what explains why the application does not start.
 */
final class LogFile
{
    public const array LEVELS = ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    private const int BYTES = 524_288;
    private const int ENTRIES = 1000;

    private string $state = '';

    /**
     * @var list<Row>
     */
    private array $rows = [];

    /**
     * @param string $path a file, or a pattern whose latest file is read: a rotated log changes its name every day
     */
    public function __construct(private readonly string $path)
    {
    }

    /**
     * Null when nothing changed since the last call.
     */
    public function read(): ?PanelResult
    {
        clearstatcache();
        $files = is_file($this->path) ? [$this->path] : array_values(array_filter(glob($this->path, \defined('GLOB_BRACE') ? \GLOB_BRACE : 0) ?: [], is_file(...)));
        usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $file = $files[0] ?? null;
        $state = null === $file ? 'none' : $file.' '.fileinode($file).' '.filesize($file).' '.filemtime($file);
        if ($state === $this->state) {
            return null;
        }
        $this->state = $state;
        $this->rows = null === $file ? [] : self::parse(self::tail($file));

        return new PanelResult(['Time', 'Level', 'Channel', 'Message'], $this->rows, false, null === $file ? 'There is no log at '.$this->path.' yet. Choose another file with --log.' : null);
    }

    /**
     * Whatever the size of the file, only its end is read.
     */
    private static function tail(string $file): string
    {
        $stream = @fopen($file, 'r');
        if (false === $stream) {
            return '';
        }
        $size = fstat($stream)['size'] ?? 0;
        $from = max(0, $size - self::BYTES);
        fseek($stream, $from);
        $text = (string) stream_get_contents($stream, self::BYTES);
        fclose($stream);

        // The first line was probably cut.
        return 0 === $from ? $text : substr($text, (int) strpos($text, "\n") + 1);
    }

    /**
     * @return list<Row> the latest first
     */
    private static function parse(string $text): array
    {
        $entries = [];
        foreach (explode("\n", mb_scrub($text)) as $line) {
            if ('' === trim($line)) {
                continue;
            }
            $entry = self::line($line);
            if (null !== $entry) {
                $entries[] = $entry;
            } elseif ([] !== $entries) {
                // A message or a trace on several lines.
                $entries[array_key_last($entries)][3] .= "\n".$line;
            } else {
                $entries[] = ['', '', '', $line];
            }
        }
        $rows = [];
        $seen = [];
        foreach (\array_slice($entries, -self::ENTRIES) as [$date, $level, $channel, $message]) {
            $message = Redactor::clean($message, 20_000);
            $time = 1 === preg_match('/\d{2}:\d{2}:\d{2}/', $date, $match) ? $match[0] : $date;
            $id = hash('xxh3', $date.$level.$channel.$message);
            $seen[$id] = ($seen[$id] ?? 0) + 1;
            $rows[] = new Row($id.'-'.$seen[$id], [$time, $level, $channel, strtok($message, "\n") ?: ''], array_filter([
                'Date' => $date,
                'Level' => $level,
                'Channel' => $channel,
                'Message' => $message,
            ], static fn (string $value): bool => '' !== $value), tone: match ($level) {
                'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY' => Tone::Bad,
                'WARNING' => Tone::Warning,
                'DEBUG' => Tone::Muted,
                default => Tone::Normal,
            });
        }

        return array_reverse($rows);
    }

    /**
     * The two formats of Monolog: a line, or JSON.
     *
     * @return array{string, string, string, string}|null
     */
    private static function line(string $line): ?array
    {
        if (1 === preg_match('/^\[([^\]]+)\] ([^\s:]+)\.([A-Z]+): (.*)$/', $line, $match)) {
            return [$match[1], $match[3], $match[2], preg_replace('/( \[\])+\s*$/', '', $match[4]) ?? $match[4]];
        }
        $data = str_starts_with($line, '{') ? json_decode($line, true) : null;
        if (!\is_array($data) || !\is_string($data['message'] ?? null)) {
            return null;
        }
        $context = $data['context'] ?? [];

        return [
            \is_string($data['datetime'] ?? null) ? $data['datetime'] : '',
            \is_string($data['level_name'] ?? null) ? $data['level_name'] : '',
            \is_string($data['channel'] ?? null) ? $data['channel'] : '',
            $data['message'].([] === $context ? '' : ' '.json_encode($context, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PARTIAL_OUTPUT_ON_ERROR)),
        ];
    }
}
