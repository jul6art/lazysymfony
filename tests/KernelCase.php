<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests;

use Jul6Art\LazySymfony\Command\Wire;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelRegistry;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\ErrorHandler\ErrorHandler;

abstract class KernelCase extends TestCase
{
    /**
     * @var list<TestKernel>
     */
    private array $kernels = [];

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->kernels as $kernel) {
            $kernel->clean();
        }
        $this->kernels = [];
        // The kernel installs its error handler and leaves it there.
        while (true) {
            $previous = set_error_handler(static fn (): bool => false);
            restore_error_handler();
            if (!\is_array($previous) || !$previous[0] instanceof ErrorHandler) {
                break;
            }
            restore_error_handler();
            restore_exception_handler();
        }
    }

    protected function boot(TestKernel $kernel = new TestKernel()): TestKernel
    {
        $this->kernels[] = $kernel;
        $kernel->boot();

        return $kernel;
    }

    /**
     * @param int<1, max> $limit
     */
    protected function rows(TestKernel $kernel, string $panel, string $search = '', int $limit = PanelQuery::LIMIT): PanelResult
    {
        return Wire::clean($this->panels($kernel)->get($panel)->rows(new PanelQuery($search, $limit)));
    }

    protected function panels(TestKernel $kernel): PanelRegistry
    {
        $panels = $kernel->getContainer()->get(PanelRegistry::class);
        self::assertInstanceOf(PanelRegistry::class, $panels);

        return $panels;
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function console(TestKernel $kernel, string $command, array $input = []): ApplicationTester
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => $command] + $input);

        return $tester;
    }
}
