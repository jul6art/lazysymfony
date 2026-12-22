<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Integration;

use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Jul6Art\LazySymfony\Bridge\Symfony\IntegrationPass;
use Jul6Art\LazySymfony\Integration\IntegrationReport;
use Jul6Art\LazySymfony\Integration\IntegrationState;
use Jul6Art\LazySymfony\Tests\Fixtures\TestKernel;
use Jul6Art\LazySymfony\Tests\Integration\Fixtures\OrphanBridge;
use Jul6Art\LazySymfony\Tests\KernelCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class IntegrationPassTest extends KernelCase
{
    public function testEveryPanelIsThereWithItsPackage(): void
    {
        $expected = ['requests', 'routes', 'messenger', 'migrations', 'scheduler', ...(TestKernel::hasEverything() ? ['entities', 'audit', 'settings', 'access'] : []), 'toys'];

        self::assertSame($expected, array_keys($this->panels($this->boot(new TestKernel(true)))->all()));
    }

    public function testWithTheFrameworkAlone(): void
    {
        $kernel = $this->boot();

        self::assertSame(['routes', 'toys'], array_keys($this->panels($kernel)->all()));
        self::assertSame(IntegrationState::NotRegistered, self::state($kernel, 'migrations'));
        self::assertSame(IntegrationState::NotConfigured, self::state($kernel, 'messenger'));
        self::assertSame(IntegrationState::NotConfigured, self::state($kernel, 'scheduler'));
    }

    public function testAnIntegrationCanBeTurnedOff(): void
    {
        $kernel = $this->boot(new TestKernel(true, config: ['integrations' => ['migrations' => false]]));

        self::assertSame(IntegrationState::Disabled, self::state($kernel, 'migrations'));
        self::assertArrayNotHasKey('migrations', $this->panels($kernel)->all());
    }

    /**
     * Red as soon as the priority goes below the 100 of Symfony's own autoconfiguration.
     */
    public function testABridgeWhoseParentDoesNotExistIsRemovedBeforeAnythingOpensIt(): void
    {
        $kernel = $this->boot(new TestKernel(build: static function (ContainerBuilder $container): void {
            $container->register(OrphanBridge::class)->setAutoconfigured(true)->setAutowired(true)->setPublic(true)
                ->addTag(IntegrationPass::TAG, ['integration' => 'orphan', 'package' => 'acme/unknown-package', 'adds' => 'Nothing']);
        }));

        self::assertSame(IntegrationState::NotInstalled, self::state($kernel, 'orphan'));
    }

    public function testARequiredIntegrationThatIsMissingStopsTheCompilation(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('lazysymfony.integrations.migrations is true, but the integration is "not_registered". Enable '.DoctrineMigrationsBundle::class.'::class');

        $this->boot(new TestKernel(config: ['integrations' => ['migrations' => true]]));
    }

    private static function state(TestKernel $kernel, string $name): ?IntegrationState
    {
        $report = $kernel->getContainer()->get(IntegrationReport::class);
        self::assertInstanceOf(IntegrationReport::class, $report);

        return array_find($report->integrations, static fn ($integration): bool => $integration->name === $name)?->state;
    }
}
