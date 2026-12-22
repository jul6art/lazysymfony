<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests;

use Jul6Art\LazySymfony\Integration\Integration;
use Jul6Art\LazySymfony\Integration\IntegrationReport;
use Jul6Art\LazySymfony\LazySymfonyBundle;

/**
 * composer.json, the README and the code promise the same things.
 */
final class ReadmeTest extends KernelCase
{
    public function testTheIntegrations(): void
    {
        $report = $this->boot()->getContainer()->get(IntegrationReport::class);
        self::assertInstanceOf(IntegrationReport::class, $report);
        self::assertSame(LazySymfonyBundle::INTEGRATIONS, array_map(static fn (Integration $integration): string => $integration->name, $report->integrations));

        $composer = json_decode((string) file_get_contents(__DIR__.'/../composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        self::assertIsArray($composer['suggest']);
        self::assertIsArray($composer['require']);
        $suggested = $composer['suggest'];
        ksort($suggested);
        $adds = array_column(array_map(static fn (Integration $integration): array => [$integration->package, $integration->adds], $report->integrations), 1, 0);
        ksort($adds);
        self::assertSame($adds, $suggested);

        $readme = (string) file_get_contents(__DIR__.'/../README.md');
        foreach ($adds as $package => $what) {
            self::assertStringContainsString(\sprintf('| `%s` | %s |', $package, $what), $readme);
        }
        self::assertSame([], array_filter(array_keys($composer['require']), static fn (int|string $package): bool => str_starts_with((string) $package, 'jul6art/')));
    }

    /**
     * The interface depends on an experimental component: one directory to rewrite, not two.
     */
    public function testOnlyTheInterfaceKnowsSymfonyTui(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__.'/../src', \FilesystemIterator::SKIP_DOTS));
        $users = [];
        foreach ($files as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            if (str_contains((string) file_get_contents($file->getPathname()), 'Component\\Tui')) {
                $users[] = basename($file->getPath());
            }
        }

        self::assertSame(['Ui'], array_values(array_unique($users)));
    }
}
