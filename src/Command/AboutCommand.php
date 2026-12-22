<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Command;

use Jul6Art\LazySymfony\Integration\Integration;
use Jul6Art\LazySymfony\Integration\IntegrationReport;
use Jul6Art\LazySymfony\Integration\IntegrationState;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'lazysymfony:about', description: 'Shows the panels of this project and the state of each integration')]
final class AboutCommand extends Command
{
    public function __construct(
        private readonly PanelRegistry $panels,
        private readonly IntegrationReport $report,
        private readonly string $environment,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'For a program');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (true === $input->getOption('json')) {
            $output->writeln(Wire::encode('about', [
                'environment' => $this->environment,
                'panels' => array_map(Wire::panel(...), array_values($this->panels->all())),
                'integrations' => array_map(static fn (Integration $integration): array => $integration->toArray() + ['remedy' => $integration->remedy()], $this->report->integrations),
            ]), OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        $io = new SymfonyStyle($input, $output);
        $io->title('lazysymfony');
        $io->text(['Open the interface with vendor/bin/lazysymfony.', '']);

        $io->section('Panels');
        $io->listing(['Logs', ...array_map(static fn (PanelInterface $panel): string => $panel->title(), array_values($this->panels->all()))]);

        $io->section('Integrations');
        $io->table(['Package', 'State', 'What it adds', 'To activate it'], array_map(static fn (Integration $integration): array => [
            $integration->package,
            IntegrationState::Active === $integration->state ? '<info>active</info>' : $integration->state->value,
            $integration->adds,
            $integration->remedy() ?? '',
        ], $this->report->integrations));

        return Command::SUCCESS;
    }
}
