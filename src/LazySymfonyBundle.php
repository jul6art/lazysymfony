<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony;

use Jul6Art\LazySymfony\Bridge\Messenger\FailureTransportsPass;
use Jul6Art\LazySymfony\Bridge\Monolog\SilentPanelsPass;
use Jul6Art\LazySymfony\Bridge\Symfony\IntegrationPass;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * At the root of the namespace on purpose: Symfony Flex looks nowhere else to enable a bundle.
 */
final class LazySymfonyBundle extends AbstractBundle
{
    public const array INTEGRATIONS = ['acl', 'audit', 'devtools', 'doctrine_mcp', 'messenger', 'migrations', 'profiler', 'scheduler', 'setting'];

    protected string $extensionAlias = 'lazysymfony';

    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $root = $definition->rootNode()->children();
        $integrations = $root->arrayNode('integrations')->addDefaultsIfNotSet()->children();
        foreach (self::INTEGRATIONS as $name) {
            $integrations->enumNode($name)
                ->info('auto: used when present. true: required, the container does not compile without it. false: never.')
                ->values(['auto', true, false])
                ->defaultValue('auto');
        }
        $integrations->end()->end();
        $root->end();
    }

    /**
     * @param array{integrations: array<string, 'auto'|bool>} $config
     */
    #[\Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter(IntegrationPass::MODES, $config['integrations']);
        $builder->setParameter(IntegrationPass::STATES, []);
        $builder->registerForAutoconfiguration(PanelInterface::class)->addTag('lazysymfony.panel');

        $container->import('../config/services.php');
    }

    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new IntegrationPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, IntegrationPass::PRIORITY);
        // After MonologBundle made a logger of each channel.
        $container->addCompilerPass(new SilentPanelsPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -200);
        $container->addCompilerPass(new FailureTransportsPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -200);
    }
}
