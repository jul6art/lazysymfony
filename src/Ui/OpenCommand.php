<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Ui;

use Jul6Art\LazySymfony\Browser\Browser;
use Jul6Art\LazySymfony\Log\LogFile;
use Jul6Art\LazySymfony\Runner\ConsoleBackend;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'lazysymfony', description: 'Everything your Symfony application is doing, in one terminal')]
final class OpenCommand extends Command
{
    public function __construct(private readonly string $directory)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('console', null, InputOption::VALUE_REQUIRED, 'How to run the console of the application, for example "docker compose exec -T php bin/console"')
            ->addOption('log', null, InputOption::VALUE_REQUIRED, 'The log to read, or a pattern whose latest file is read');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!stream_isatty(\STDIN) || !stream_isatty(\STDOUT)) {
            $output->writeln('This needs a terminal. For a script: bin/console lazysymfony:panel --json.');

            return Command::FAILURE;
        }

        $console = $input->getOption('console');
        $log = $input->getOption('log');
        // glob() would read the brackets of the directory as a pattern.
        $default = addcslashes($this->directory, '*?[]{}\\').'/var/log/dev{,-*}.log';

        $browser = new Browser(
            \is_string($console) ? new ConsoleBackend($this->directory, ConsoleBackend::split($console)) : new ConsoleBackend($this->directory),
            new LogFile(\is_string($log) ? $log : $default),
            LinkOpener::open(...),
        );
        new Screen($browser, new Painter('' === (string) getenv('NO_COLOR')))->run();

        return Command::SUCCESS;
    }
}
