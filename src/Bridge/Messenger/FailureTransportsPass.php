<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\Messenger;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The failure transports are only known to the commands of Messenger: takes them from there, once Messenger has set them.
 */
final class FailureTransportsPass implements CompilerPassInterface
{
    private const string COMMAND = 'console.command.messenger_failed_messages_show';

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(MessengerPanel::class) && $container->hasDefinition(self::COMMAND)) {
            $container->getDefinition(MessengerPanel::class)->setArgument('$failures', $container->getDefinition(self::COMMAND)->getArgument(1));
        }
    }
}
