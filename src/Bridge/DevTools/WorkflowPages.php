<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\DevTools;

use Composer\InstalledVersions;
use Symfony\Component\Process\Process;

/**
 * The pages DevTools wrote about the code behind a route.
 */
final readonly class WorkflowPages
{
    /**
     * @param non-empty-list<string>|null $command how to run devtools, for the tests
     */
    public function __construct(
        private string $projectDir,
        private ?array $command = null,
    ) {
    }

    public function of(string $route, ?string $file): string
    {
        if (null === $file) {
            return \sprintf('The code of the route "%s" was not found.', $route);
        }
        if (!is_dir($this->projectDir.'/.devtools')) {
            return 'DevTools has not documented this project yet: run vendor/bin/devtools workflows:inspect.';
        }

        $command = $this->command ?? [\PHP_BINARY, InstalledVersions::getInstallPath('jul6art/devtools').'/bin/devtools'];
        $process = new Process([...$command, 'workflows:impact', '--format=json', '--path='.$this->projectDir, $file], $this->projectDir, timeout: 20);
        $process->run();
        $answer = json_decode($process->getOutput(), true);
        if (!\is_array($answer) || !\is_array($answer['workflows'] ?? null)) {
            throw new \RuntimeException('DevTools gave no answer. '.trim($process->getErrorOutput()));
        }

        $pages = [];
        foreach ($answer['workflows'] as $workflow) {
            if (\is_array($workflow) && \is_string($workflow['title'] ?? null) && \is_string($workflow['page'] ?? null)) {
                $pages[] = $workflow['title']."\n    ".$workflow['page'];
            }
        }

        return [] === $pages ? 'No workflow covers this controller.' : implode("\n", $pages);
    }
}
