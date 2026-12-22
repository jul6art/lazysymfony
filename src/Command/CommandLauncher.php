<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Command;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Runs an official command of the application, instead of redoing what it does.
 */
final readonly class CommandLauncher
{
    public function __construct(private KernelInterface $kernel)
    {
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return string everything the command said
     *
     * @throws \RuntimeException with everything the command said, when it failed
     */
    public function run(string $command, array $arguments): string
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $input = new ArrayInput(['command' => $command] + $arguments);
        $input->setInteractive(false);
        $output = new BufferedOutput();
        $code = $application->run($input, $output);
        $said = trim($output->fetch());

        return 0 === $code ? $said : throw new \RuntimeException('' === $said ? \sprintf('"%s" failed with the code %d.', $command, $code) : $said);
    }
}
