<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Command;

use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelRegistry;
use Jul6Art\LazySymfony\Panel\Row;
use Monolog\Logger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'lazysymfony:panel', description: 'Prints the rows of a panel')]
final class PanelCommand extends Command
{
    /**
     * @param iterable<object> $loggers those of Monolog, when it is there
     */
    public function __construct(
        private readonly PanelRegistry $panels,
        private readonly iterable $loggers = [],
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument('panel', InputArgument::REQUIRED, 'Its id', null, fn (): array => array_keys($this->panels->all()))
            ->addOption('search', null, InputOption::VALUE_REQUIRED, 'Words that each row must contain', '')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'How many rows, at most', (string) PanelQuery::LIMIT)
            ->addOption('json', null, InputOption::VALUE_NONE, 'For a program');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = $input->getArgument('panel');
        $search = $input->getOption('search');
        $limit = $input->getOption('limit');
        \assert(\is_string($id) && \is_string($search) && \is_string($limit));

        // Reading is not worth a line in the log. An action is, and keeps its own.
        foreach ($this->loggers as $logger) {
            if ($logger instanceof Logger) {
                $logger->setHandlers([]);
            }
        }

        try {
            $result = Wire::clean($this->panels->get($id)->rows(new PanelQuery($search, max(1, min(PanelQuery::LIMIT, (int) $limit)))));
        } catch (\Throwable $exception) {
            if (true !== $input->getOption('json')) {
                throw $exception;
            }
            $output->writeln(Wire::message('error', $exception->getMessage()), OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }

        if (true === $input->getOption('json')) {
            $output->writeln(Wire::encode('panel', Wire::result($result)), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        $io = new SymfonyStyle($input, $output);
        $io->table($result->columns, array_map(static fn (Row $row): array => array_map(OutputFormatter::escape(...), $row->cells), $result->rows));
        if ($result->truncated) {
            $io->text('There are more rows: search with --search.');
        }
        if (null !== $result->notice) {
            $io->text(OutputFormatter::escape($result->notice));
        }

        return Command::SUCCESS;
    }
}
