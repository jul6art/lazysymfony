<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Bridge;

use Jul6Art\LazySymfony\Panel\ActionRunner;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\Tone;
use Jul6Art\LazySymfony\Tests\Fixtures\SendInvoice;
use Jul6Art\LazySymfony\Tests\Fixtures\SendInvoiceHandler;
use Jul6Art\LazySymfony\Tests\Fixtures\TestKernel;
use Jul6Art\LazySymfony\Tests\KernelCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Each panel with the real package behind it.
 */
final class PanelsTest extends KernelCase
{
    #[\Override]
    protected function tearDown(): void
    {
        SendInvoiceHandler::$works = false;
        parent::tearDown();
    }

    public function testRoutes(): void
    {
        $result = $this->rows($this->boot(), 'routes', 'order GET');

        self::assertSame(['order_show', 'GET', '/orders/{id}', 'ShopController::show'], [...\array_slice($result->rows[0]->cells, 0, 3), substr(strrchr($result->rows[0]->cells[3], '\\') ?: '', 1)]);
        self::assertCount(1, $result->rows);
        self::assertStringContainsString('\d+', implode(' ', $result->rows[0]->detail));
    }

    public function testTheLimitIsKeptAndSaid(): void
    {
        $result = $this->rows($this->boot(), 'routes', limit: 1);

        self::assertCount(1, $result->rows);
        self::assertTrue($result->truncated);
    }

    public function testRequests(): void
    {
        $kernel = $this->boot(new TestKernel(true));
        self::assertSame('No request was profiled yet.', $this->rows($kernel, 'requests')->notice);

        self::visit($kernel, '/orders/3');
        self::visit($kernel, '/orders/300?token=hunter2');
        self::visit($kernel, '/orders/fail');

        $rows = $this->rows($kernel, 'requests')->rows;
        // The error page is a request of its own for the profiler. It is not one for a human.
        self::assertCount(3, $rows);
        $byPath = array_column(array_map(static fn (Row $row): array => [$row->cells[5], $row], $rows), 1, 0);
        self::assertSame([Tone::Normal, Tone::Warning, Tone::Bad], [$byPath['/orders/3']->tone, $byPath['/orders/300?token=***']->tone, $byPath['/orders/fail']->tone]);
        self::assertSame('200', $byPath['/orders/3']->cells[2]);
        self::assertSame('order_show', $byPath['/orders/3']->detail['Route']);
        self::assertStringEndsWith('ShopController::show', $byPath['/orders/3']->detail['Controller']);
    }

    public function testAFailedMessageIsRetried(): void
    {
        $kernel = $this->boot(new TestKernel(true));
        $failed = $this->failMessages($kernel);

        self::assertSame(['failed', 'SendInvoice'], [$failed->cells[0], $failed->cells[2]]);
        self::assertStringContainsString('password=***', $failed->cells[4]);
        self::assertStringContainsString('(SendInvoice) again, now?', $failed->actions['retry']);

        SendInvoiceHandler::$works = true;
        self::run_($kernel, 'messenger', 'retry', $failed->id);

        self::assertNull(self::failed($this->rows($kernel, 'messenger')));
    }

    public function testAFailedMessageIsRemovedAndNoOther(): void
    {
        $kernel = $this->boot(new TestKernel(true));
        $failed = $this->failMessages($kernel, 2);

        self::run_($kernel, 'messenger', 'remove', $failed->id);

        $left = self::failed($this->rows($kernel, 'messenger'));
        self::assertNotNull($left);
        self::assertNotSame($failed->id, $left->id);
    }

    public function testMigrationsAreAppliedOneByOne(): void
    {
        $kernel = $this->boot(new TestKernel(true));
        [$first, $second] = $this->rows($kernel, 'migrations')->rows;
        self::assertSame(['pending', 'Version20260101000000', '', 'The orders'], $first->cells);
        self::assertArrayHasKey('apply', $first->actions);
        // Applying the second one alone would skip the first one.
        self::assertSame([], $second->actions);

        self::assertStringContainsString('Version20260101000000', self::run_($kernel, 'migrations', 'apply', $first->id));

        $rows = $this->rows($kernel, 'migrations')->rows;
        self::assertSame(['pending Version20260201000000', 'applied Version20260101000000'], array_map(static fn (Row $row): string => $row->cells[0].' '.$row->cells[1], $rows));
        self::assertArrayHasKey('apply', $rows[0]->actions);
    }

    public function testAMigrationThatFailsShowsItsWholeError(): void
    {
        $kernel = $this->boot(new TestKernel(true, migrations: 'BrokenMigrations'));
        $row = $this->rows($kernel, 'migrations')->rows[0];

        try {
            self::run_($kernel, 'migrations', 'apply', $row->id);
            self::fail('It should have failed.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('no such table: nowhere', $exception->getMessage());
        }
        self::assertSame('pending', $this->rows($kernel, 'migrations')->rows[0]->cells[0]);
    }

    public function testTheNextScheduledTaskIsFirst(): void
    {
        $rows = $this->rows($this->boot(new TestKernel(true)), 'scheduler')->rows;

        self::assertSame(['every 1 hour', 'every 1 day'], array_map(static fn (Row $row): string => $row->cells[2], $rows));
        self::assertSame('nightly', $rows[0]->cells[1]);
        self::assertGreaterThan(date('Y-m-d H:i:s'), $rows[0]->cells[0]);
    }

    private function failMessages(TestKernel $kernel, int $count = 1): Row
    {
        $bus = $kernel->getContainer()->get('messenger.default_bus');
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        for ($order = 1; $order <= $count; ++$order) {
            $bus->dispatch(new SendInvoice($order));
        }
        self::assertSame($count.' waiting', array_find($this->rows($kernel, 'messenger')->rows, static fn (Row $row): bool => 'async' === $row->id)?->cells[2]);
        $this->console($kernel, 'messenger:consume', ['receivers' => ['async'], '--limit' => $count]);

        $failed = self::failed($this->rows($kernel, 'messenger'));
        self::assertNotNull($failed);

        return $failed;
    }

    private static function failed(PanelResult $result): ?Row
    {
        return array_find($result->rows, static fn (Row $row): bool => [] !== $row->actions);
    }

    private static function run_(TestKernel $kernel, string $panel, string $action, string $row, string $input = ''): string
    {
        $runner = $kernel->getContainer()->get(ActionRunner::class);
        self::assertInstanceOf(ActionRunner::class, $runner);

        return $runner->run($panel, $action, $row, $input, true);
    }

    private static function visit(TestKernel $kernel, string $url): Response
    {
        $request = Request::create($url);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        return $response;
    }
}
