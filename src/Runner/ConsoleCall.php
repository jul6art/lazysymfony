<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Runner;

use Jul6Art\LazySymfony\Security\Redactor;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final readonly class ConsoleCall implements Call
{
    public function __construct(private Process $process)
    {
    }

    #[\Override]
    public function answer(): ?Answer
    {
        try {
            $this->process->checkTimeout();
        } catch (ProcessTimedOutException) {
            return Answer::error(\sprintf('The console gave no answer in %d seconds.', (int) $this->process->getTimeout()));
        }
        if ($this->process->isRunning()) {
            return null;
        }

        // The application may print something around the answer, a deprecation for example: the last object is the good one.
        foreach (array_reverse(explode("\n", $this->process->getOutput())) as $line) {
            $data = str_starts_with($line, '{') ? json_decode($line, true) : null;
            if (\is_array($data) && \is_string($data['lazysymfony'] ?? null)) {
                return new Answer($data['lazysymfony'], $data);
            }
        }

        $said = trim($this->process->getErrorOutput()) ?: trim($this->process->getOutput());

        return Answer::error(1 === preg_match('/"lazysymfony(:\w+)?"/', $said)
            ? 'The application does not know the lazysymfony commands: enable LazySymfonyBundle in config/bundles.php for the dev environment.'
            : 'The application does not start. '.Redactor::clean($said));
    }

    #[\Override]
    public function cancel(): void
    {
        $this->process->stop(0);
    }
}
