<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Command;

use Jul6Art\LazySymfony\Panel\ActionRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'lazysymfony:action', description: 'Runs an action of a panel on one of its rows')]
final class ActionCommand extends Command
{
    public function __construct(private readonly ActionRunner $actions)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addArgument('panel', InputArgument::REQUIRED, 'The id of the panel')
            ->addArgument('action', InputArgument::REQUIRED, 'The id of the action')
            ->addArgument('row', InputArgument::REQUIRED, 'The id of the row')
            ->addOption('input', null, InputOption::VALUE_REQUIRED, 'The value the action asks for', '')
            ->addOption('yes', null, InputOption::VALUE_NONE, 'Confirms an action that changes something')
            ->addOption('json', null, InputOption::VALUE_NONE, 'For a program');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $json = true === $input->getOption('json');
        [$panel, $action, $row, $value] = [$input->getArgument('panel'), $input->getArgument('action'), $input->getArgument('row'), $input->getOption('input')];
        \assert(\is_string($panel) && \is_string($action) && \is_string($row) && \is_string($value));

        try {
            $said = Wire::text($this->actions->run($panel, $action, $row, $value, true === $input->getOption('yes')));
        } catch (\Throwable $exception) {
            $why = Wire::text($exception->getMessage());
            $output->writeln($json ? Wire::message('error', $why) : '<error>'.OutputFormatter::escape($why).'</error>', $json ? OutputInterface::OUTPUT_RAW : OutputInterface::OUTPUT_NORMAL);

            return Command::FAILURE;
        }

        $output->writeln($json ? Wire::message('done', $said) : $said, OutputInterface::OUTPUT_RAW);

        return Command::SUCCESS;
    }
}
