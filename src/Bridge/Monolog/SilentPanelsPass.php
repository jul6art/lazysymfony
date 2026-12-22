<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\Monolog;

use Jul6Art\LazySymfony\Command\PanelCommand;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * A panel is read again every other second. Its SQL queries would fill the very log that the interface shows.
 */
final class SilentPanelsPass implements CompilerPassInterface
{
    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $loggers = array_filter(
            $container->getServiceIds(),
            static fn (string $id): bool => str_starts_with($id, 'monolog.logger') && $container->hasDefinition($id) && !$container->getDefinition($id)->isAbstract() && !$container->getDefinition($id)->isSynthetic(),
        );
        if ($container->hasDefinition(PanelCommand::class)) {
            $container->getDefinition(PanelCommand::class)->setArgument('$loggers', new IteratorArgument(array_values(array_map(static fn (string $id): Reference => new Reference($id), $loggers))));
        }
    }
}
