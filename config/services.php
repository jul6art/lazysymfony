<?php

declare(strict_types=1);

use Jul6Art\LazySymfony\Bridge\AclBundle\AccessPanel;
use Jul6Art\LazySymfony\Bridge\AuditBundle\AuditPanel;
use Jul6Art\LazySymfony\Bridge\DevTools\WorkflowPages;
use Jul6Art\LazySymfony\Bridge\DoctrineMcp\EntitiesPanel;
use Jul6Art\LazySymfony\Bridge\Messenger\MessengerPanel;
use Jul6Art\LazySymfony\Bridge\Migrations\MigrationsPanel;
use Jul6Art\LazySymfony\Bridge\Profiler\RequestsPanel;
use Jul6Art\LazySymfony\Bridge\Scheduler\SchedulerPanel;
use Jul6Art\LazySymfony\Bridge\SettingBundle\SettingsPanel;
use Jul6Art\LazySymfony\Bridge\Symfony\IntegrationPass;
use Jul6Art\LazySymfony\Command\AboutCommand;
use Jul6Art\LazySymfony\Command\ActionCommand;
use Jul6Art\LazySymfony\Command\CommandLauncher;
use Jul6Art\LazySymfony\Command\PanelCommand;
use Jul6Art\LazySymfony\Integration\IntegrationReport;
use Jul6Art\LazySymfony\Panel\ActionRunner;
use Jul6Art\LazySymfony\Panel\PanelRegistry;
use Jul6Art\LazySymfony\Panel\RoutesPanel;
use Jul6Art\LazySymfony\Panel\SourceLinker;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(PanelRegistry::class)->args([tagged_iterator('lazysymfony.panel')]);
    $services->set(ActionRunner::class)->args([service(PanelRegistry::class), param('kernel.environment')]);
    $services->set(CommandLauncher::class)->args([service('kernel')]);
    $services->set(SourceLinker::class)->args([service('debug.file_link_formatter')->nullOnInvalid()]);
    $services->set(IntegrationReport::class)->args([param(IntegrationPass::STATES)]);
    $services->set(AboutCommand::class)
        ->args([service(PanelRegistry::class), service(IntegrationReport::class), param('kernel.environment')])
        ->tag('console.command');
    $services->set(PanelCommand::class)->args([service(PanelRegistry::class)])->tag('console.command');
    $services->set(ActionCommand::class)->args([service(ActionRunner::class)])->tag('console.command');

    // The priority is the order of the tabs.
    $services->set(RoutesPanel::class)
        ->args([service('router')->nullOnInvalid(), service(SourceLinker::class), service(WorkflowPages::class)->nullOnInvalid()])
        ->tag('lazysymfony.panel', ['priority' => 90]);

    // Optional packages. Each service is written here and never loaded from a directory: its class may not be loadable.
    // IntegrationPass removes those that cannot work.
    $services->set(RequestsPanel::class)
        ->args([service('profiler'), service(SourceLinker::class)])
        ->tag('lazysymfony.panel', ['priority' => 100])
        ->tag(IntegrationPass::TAG, [
            'integration' => 'profiler',
            'package' => 'symfony/web-profiler-bundle',
            'bundle' => 'Symfony\Bundle\WebProfilerBundle\WebProfilerBundle',
            'service' => 'profiler',
            'adds' => 'The requests panel',
        ]);
    $services->set(MessengerPanel::class)
        ->args(['$transports' => service('messenger.receiver_locator'), '$failures' => null, '$commands' => service(CommandLauncher::class)])
        ->tag('lazysymfony.panel', ['priority' => 80])
        ->tag(IntegrationPass::TAG, [
            'integration' => 'messenger',
            'package' => 'symfony/messenger',
            'service' => 'messenger.receiver_locator',
            'adds' => 'The Messenger panel: transports, failed messages, retry',
        ]);
    $services->set(MigrationsPanel::class)
        ->args([service('doctrine.migrations.dependency_factory'), service(CommandLauncher::class)])
        ->tag('lazysymfony.panel', ['priority' => 70])
        ->tag(IntegrationPass::TAG, [
            'integration' => 'migrations',
            'package' => 'doctrine/doctrine-migrations-bundle',
            'bundle' => 'Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle',
            'service' => 'doctrine.migrations.dependency_factory',
            'adds' => 'The migrations panel',
        ]);
    $services->set(SchedulerPanel::class)
        ->args([tagged_locator('scheduler.schedule_provider', 'name')])
        ->tag('lazysymfony.panel', ['priority' => 60])
        ->tag(IntegrationPass::TAG, [
            'integration' => 'scheduler',
            'package' => 'symfony/scheduler',
            'service' => 'scheduler.messenger_transport_factory',
            'adds' => 'The scheduled tasks panel',
        ]);
    $services->set(EntitiesPanel::class)
        ->args([service('Jul6Art\DoctrineMcp\Mapping\MappingReader'), service(SourceLinker::class)])
        ->tag('lazysymfony.panel', ['priority' => 50])
        ->tag(IntegrationPass::TAG, [
            'integration' => 'doctrine_mcp',
            'package' => 'jul6art/doctrine-mcp',
            'bundle' => 'Jul6Art\DoctrineMcp\DoctrineMcpBundle',
            'adds' => 'The entities panel',
        ]);
    $services->set(AuditPanel::class)
        ->args([service('doctrine')])
        ->tag('lazysymfony.panel', ['priority' => 40])
        ->tag(IntegrationPass::TAG, [
            'integration' => 'audit',
            'package' => 'jul6art/audit-bundle',
            'bundle' => 'Jul6Art\AuditBundle\AuditBundle',
            'adds' => 'The panel of the latest audited writes',
        ]);
    $services->set(SettingsPanel::class)
        ->args([service('Jul6Art\SettingBundle\Resolver\SettingResolver'), service(CommandLauncher::class)])
        ->tag('lazysymfony.panel', ['priority' => 30])
        ->tag(IntegrationPass::TAG, [
            'integration' => 'setting',
            'package' => 'jul6art/setting-bundle',
            'bundle' => 'Jul6Art\SettingBundle\SettingBundle',
            'service' => 'Jul6Art\SettingBundle\Resolver\SettingResolver',
            'adds' => 'The settings panel, where a value can be changed',
        ]);
    $services->set(AccessPanel::class)
        ->args([service('Jul6Art\AclBundle\Contract\PermissionCatalogInterface'), service('security.user_providers'), service('security.access.decision_manager')])
        ->tag('lazysymfony.panel', ['priority' => 20])
        ->tag(IntegrationPass::TAG, [
            'integration' => 'acl',
            'package' => 'jul6art/acl-bundle',
            'bundle' => 'Jul6Art\AclBundle\AclBundle',
            'service' => 'Jul6Art\AclBundle\Contract\PermissionCatalogInterface',
            'adds' => 'The "can this person do that?" panel',
        ]);
    // A command-line tool: being installed is enough.
    $services->set(WorkflowPages::class)
        ->args([param('kernel.project_dir')])
        ->tag(IntegrationPass::TAG, [
            'integration' => 'devtools',
            'package' => 'jul6art/devtools',
            'adds' => 'The workflow pages of a route',
        ]);
};
