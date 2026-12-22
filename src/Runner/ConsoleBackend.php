<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Runner;

use Symfony\Component\Process\Process;

/**
 * One command of the application per request. That is what keeps the interface alive when the application is broken.
 */
final readonly class ConsoleBackend implements Backend
{
    /**
     * @param non-empty-list<string> $console how to run the console, one argument per item: never a shell string
     */
    public function __construct(
        private string $directory,
        private array $console = [\PHP_BINARY, 'bin/console'],
    ) {
    }

    /**
     * "docker compose exec -T php bin/console", as typed in a terminal.
     *
     * @return non-empty-list<string>
     */
    public static function split(string $console): array
    {
        $arguments = array_values(array_filter(array_map(strval(...), str_getcsv(trim($console), ' ', '"', '')), static fn (string $argument): bool => '' !== $argument));

        return [] === $arguments ? throw new \InvalidArgumentException('The console command is empty.') : $arguments;
    }

    #[\Override]
    public function start(array $arguments, int $timeout): Call
    {
        // Without an input: the keyboard belongs to the interface.
        $process = new Process([...$this->console, ...$arguments], $this->directory, timeout: $timeout);
        try {
            $process->start();
        } catch (\Throwable $exception) {
            return new FailedCall('The console could not be started. '.$exception->getMessage());
        }

        return new ConsoleCall($process);
    }
}
