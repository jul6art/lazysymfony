<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\Migrations;

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\Metadata\ExecutedMigration;
use Jul6Art\LazySymfony\Command\CommandLauncher;
use Jul6Art\LazySymfony\Panel\Action;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\Tone;

final readonly class MigrationsPanel implements PanelInterface
{
    public function __construct(
        private DependencyFactory $migrations,
        private CommandLauncher $commands,
    ) {
    }

    #[\Override]
    public static function id(): string
    {
        return 'migrations';
    }

    #[\Override]
    public function title(): string
    {
        return 'Migrations';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        $calculator = $this->migrations->getMigrationStatusCalculator();
        $pending = array_values($calculator->getNewMigrations()->getItems());
        $executed = array_reverse($this->migrations->getMetadataStorage()->getExecutedMigrations()->getItems());
        $gone = array_map(static fn (ExecutedMigration $migration): string => (string) $migration->getVersion(), $calculator->getExecutedUnavailableMigrations()->getItems());

        $rows = array_map($this->pending(...), $pending, array_keys($pending));
        foreach ($executed as $migration) {
            $version = (string) $migration->getVersion();
            $missing = \in_array($version, $gone, true);
            $rows[] = new Row($version, [$missing ? 'missing' : 'applied', self::short($version), $migration->getExecutedAt()?->format('Y-m-d H:i') ?? '', $missing ? 'Applied, but its file is not in the code' : ''], [
                'Version' => $version,
                'State' => $missing ? 'applied, but its file is not in the code: it often comes from another branch' : 'applied',
                'Applied' => $migration->getExecutedAt()?->format(\DATE_ATOM) ?? 'unknown',
            ], tone: $missing ? Tone::Warning : Tone::Muted);
        }

        return PanelResult::of($query, ['State', 'Version', 'Applied', 'Description'], $rows, [] === $rows ? 'This application has no migration.' : null);
    }

    #[\Override]
    public function actions(): array
    {
        // Only the first one waiting offers it, so "next" is that one: never all of them at once.
        return [new Action('apply', 'a', 'apply', fn (): string => $this->commands->run('doctrine:migrations:migrate', ['version' => 'next']))];
    }

    private function pending(AvailableMigration $migration, int $position): Row
    {
        $version = (string) $migration->getVersion();
        $description = $migration->getMigration()->getDescription();

        return new Row($version, ['pending', self::short($version), '', $description], array_filter([
            'Version' => $version,
            'State' => 0 === $position ? 'pending, the next one' : 'pending',
            'Description' => $description,
        ], static fn (string $value): bool => '' !== $value), 0 === $position ? [
            'apply' => \sprintf('Apply %s on the database "%s"?', self::short($version), $this->migrations->getConnection()->getDatabase() ?? 'default'),
        ] : [], tone: Tone::Warning);
    }

    private static function short(string $version): string
    {
        return ltrim(strrchr($version, '\\') ?: $version, '\\');
    }
}
