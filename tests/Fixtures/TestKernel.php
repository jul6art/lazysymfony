<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Jul6Art\AclBundle\AclBundle;
use Jul6Art\AclBundle\Contract\PermissionCatalogInterface;
use Jul6Art\AuditBundle\AuditBundle;
use Jul6Art\CoreBundle\CoreBundle;
use Jul6Art\DoctrineMcp\DoctrineMcpBundle;
use Jul6Art\LazySymfony\LazySymfonyBundle;
use Jul6Art\LazySymfony\Tests\Fixtures\Bridge\ActivityLog;
use Jul6Art\LazySymfony\Tests\Fixtures\Bridge\Permissions;
use Jul6Art\LazySymfony\Tests\Fixtures\Bridge\Settings;
use Jul6Art\LazySymfony\Tests\Fixtures\Bridge\SettingValue;
use Jul6Art\SettingBundle\SettingBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\MonologBundle\MonologBundle;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\BundleInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RouteCollection;

/**
 * An application with the framework alone, or with every package a bridge knows.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private readonly string $directory;

    /**
     * @param bool                                    $full    with every optional package
     * @param array<string, mixed>                    $config  of lazysymfony
     * @param list<class-string<BundleInterface>>     $without
     * @param (\Closure(ContainerBuilder): void)|null $build
     */
    public function __construct(
        private readonly bool $full = false,
        string $environment = 'dev',
        private readonly array $config = [],
        private readonly array $without = [],
        private readonly ?\Closure $build = null,
        private readonly string $migrations = 'Migrations',
        private readonly bool $monolog = false,
    ) {
        parent::__construct($environment, true);
        $this->directory = sys_get_temp_dir().'/lazysymfony-tests/'.getmypid().'-'.bin2hex(random_bytes(4));
    }

    /**
     * The packages of the bridges need the latest PHP: the suite also runs without them.
     */
    public static function hasEverything(): bool
    {
        return class_exists(AclBundle::class) && class_exists(AuditBundle::class) && class_exists(SettingBundle::class);
    }

    #[\Override]
    public function registerBundles(): iterable
    {
        $optional = $this->full ? [SecurityBundle::class, TwigBundle::class, DoctrineBundle::class, DoctrineMigrationsBundle::class, WebProfilerBundle::class, ...(self::hasEverything() ? [CoreBundle::class, AuditBundle::class, SettingBundle::class, AclBundle::class, DoctrineMcpBundle::class] : [])] : [];
        foreach ([FrameworkBundle::class, ...($this->monolog ? [MonologBundle::class] : []), ...array_diff($optional, $this->without), LazySymfonyBundle::class] as $bundle) {
            yield new $bundle();
        }
    }

    #[\Override]
    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    #[\Override]
    public function getCacheDir(): string
    {
        return $this->directory;
    }

    #[\Override]
    public function getLogDir(): string
    {
        return $this->directory;
    }

    #[\Override]
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $framework = ['secret' => 'test', 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => true], 'router' => ['utf8' => true, 'resource' => 'kernel::loadRoutes', 'type' => 'service']];
            if ($this->full) {
                $framework += [
                    'profiler' => ['collect' => true],
                    'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
                    'csrf_protection' => true,
                    'translator' => ['fallbacks' => ['en']],
                    'scheduler' => ['enabled' => true],
                    'messenger' => [
                        'failure_transport' => 'failed',
                        'transports' => [
                            'async' => ['dsn' => 'doctrine://default?queue_name=async', 'retry_strategy' => ['max_retries' => 0]],
                            'failed' => 'doctrine://default?queue_name=failed',
                        ],
                        'routing' => [SendInvoice::class => 'async'],
                    ],
                ];
                $this->configureOthers($container);
            } else {
                $framework += ['messenger' => ['enabled' => false], 'scheduler' => ['enabled' => false]];
            }
            $container->loadFromExtension('framework', $framework);
            $container->loadFromExtension('lazysymfony', $this->config);
            if ($this->monolog) {
                $container->loadFromExtension('monolog', ['handlers' => ['main' => ['type' => 'stream', 'path' => '%kernel.logs_dir%/dev.log', 'level' => 'debug']]]);
            } else {
                $container->register('logger', NullLogger::class);
            }
            // A panel of someone else, found by autoconfiguration.
            $container->autowire(ToyPanel::class)->setAutoconfigured(true);
            $container->register('kernel', self::class)->setSynthetic(true)->addTag('routing.route_loader')->setPublic(true);
            if ($this->build instanceof \Closure) {
                ($this->build)($container);
            }
            $container->addObjectResource($this);
        });
    }

    public function loadRoutes(LoaderInterface $loader): RouteCollection
    {
        $file = __DIR__.'/routes.php';
        $phpLoader = $loader->getResolver()->resolve($file, 'php');
        \assert($phpLoader instanceof PhpFileLoader);
        $collection = new RouteCollection();
        $routes = new RoutingConfigurator($collection, $phpLoader, $file, $file, 'dev');
        $routes->add('order_show', '/orders/{id}')->controller([ShopController::class, 'show'])->methods(['GET'])->requirements(['id' => '\d+']);
        $routes->add('order_fail', '/orders/fail')->controller([ShopController::class, 'fail']);

        return $collection;
    }

    public function clean(): void
    {
        $this->shutdown();
        new Filesystem()->remove($this->directory);
    }

    #[\Override]
    protected function build(ContainerBuilder $container): void
    {
        // The tests read private services.
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                foreach ($container->getDefinitions() as $id => $definition) {
                    if (str_starts_with($id, 'Jul6Art\\') || 'messenger.default_bus' === $id) {
                        $definition->setPublic(true);
                    }
                }
            }
        }, PassConfig::TYPE_BEFORE_REMOVING);
    }

    private function configureOthers(ContainerBuilder $container): void
    {
        $container->autowire(ShopController::class)->setPublic(true)->addTag('controller.service_arguments');
        $container->autowire(SendInvoiceHandler::class)->setAutoconfigured(true);
        $container->autowire(NightlySchedule::class)->setAutoconfigured(true);
        $bundles = iterator_to_array($this->registerBundles());
        $has = static fn (string $class): bool => array_any($bundles, static fn (BundleInterface $bundle): bool => $bundle::class === $class);

        if ($has(SecurityBundle::class)) {
            $container->loadFromExtension('security', [
                'providers' => ['people' => ['memory' => ['users' => ['ada@example.org' => ['roles' => ['ROLE_BUYER']]]]]],
                'firewalls' => ['main' => ['security' => false]],
            ]);
            $container->autowire(BuyerVoter::class)->setAutoconfigured(true);
        }
        if ($has(DoctrineBundle::class)) {
            $bridge = $has(AuditBundle::class);
            $container->loadFromExtension('doctrine', [
                'dbal' => ['url' => 'pdo-sqlite:///'.$this->directory.'/app.db'],
                'orm' => ['mappings' => ['Tests' => ['type' => 'attribute', 'dir' => __DIR__.($bridge ? '/Bridge' : '/Entity'), 'prefix' => __NAMESPACE__.($bridge ? '\\Bridge' : '\\Entity'), 'is_bundle' => false]]],
            ]);
        }
        if ($has(DoctrineMigrationsBundle::class)) {
            $container->loadFromExtension('doctrine_migrations', ['migrations_paths' => [__NAMESPACE__.'\\'.$this->migrations => __DIR__.'/'.$this->migrations]]);
        }
        if ($has(AuditBundle::class)) {
            $container->loadFromExtension('audit', ['log_class' => ActivityLog::class]);
        }
        if ($has(SettingBundle::class)) {
            $container->loadFromExtension('setting', ['levels' => ['user'], 'storage' => ['value_class' => SettingValue::class]]);
            $container->register(Settings::class)->setAutoconfigured(true);
        }
        if ($has(AclBundle::class)) {
            $container->register(Permissions::class);
            $container->setAlias(PermissionCatalogInterface::class, Permissions::class);
        }
    }
}
