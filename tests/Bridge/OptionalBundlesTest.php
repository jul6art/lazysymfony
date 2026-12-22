<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Bridge;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Jul6Art\LazySymfony\Bridge\DevTools\WorkflowPages;
use Jul6Art\LazySymfony\Tests\Fixtures\Bridge\ActivityLog;
use Jul6Art\LazySymfony\Tests\Fixtures\TestKernel;
use Jul6Art\LazySymfony\Tests\KernelCase;

final class OptionalBundlesTest extends KernelCase
{
    private TestKernel $kernel;

    #[\Override]
    protected function setUp(): void
    {
        if (!TestKernel::hasEverything()) {
            self::markTestSkipped('These packages need the latest PHP.');
        }
        $this->kernel = $this->boot(new TestKernel(true));
    }

    public function testEntities(): void
    {
        $row = $this->rows($this->kernel, 'entities', 'shop_order')->rows[0];

        self::assertSame(['Order', 'shop_order', '2', 'replaces'], $row->cells);
        self::assertSame('float, column ttl, nullable', $row->detail['total']);
    }

    public function testAuditShowsTheFieldsAndNeverTheirValues(): void
    {
        $manager = $this->manager();
        $manager->persist(new ActivityLog('order.updated', userId: 7, targetType: 'Order', targetId: '12', payload: ['total' => ['old' => 'secret-old', 'new' => 'secret-new']]));
        $manager->flush();

        $result = $this->rows($this->kernel, 'audit');

        self::assertSame(['order.updated', 'Order 12', '#7'], \array_slice($result->rows[0]->cells, 1, 3));
        self::assertStringNotContainsString('secret-', serialize($result));
    }

    public function testASettingIsChangedOnce(): void
    {
        $this->manager();
        $row = $this->rows($this->kernel, 'settings', 'lifetime')->rows[0];
        self::assertSame(['invoice.lifetime_days', '7', 'default', 'int'], $row->cells);
        // Its name says that it is a secret.
        self::assertSame('***', $this->rows($this->kernel, 'settings', 'api_key')->rows[0]->cells[1]);

        $said = $this->console($this->kernel, 'lazysymfony:action', ['panel' => 'settings', 'action' => 'set', 'row' => $row->id, '--input' => '14', '--yes' => true]);

        self::assertSame(0, $said->getStatusCode(), $said->getDisplay());
        self::assertSame('14', $this->rows($this->kernel, 'settings', 'lifetime')->rows[0]->cells[1]);
        // Above the maximum.
        self::assertSame(1, $this->console($this->kernel, 'lazysymfony:action', ['panel' => 'settings', 'action' => 'set', 'row' => $row->id, '--input' => '99', '--yes' => true])->getStatusCode());
    }

    public function testWhatAPersonMayDo(): void
    {
        self::assertStringContainsString('identifier of a user', (string) $this->rows($this->kernel, 'access')->notice);
        self::assertSame('No user is identified by "nobody".', $this->rows($this->kernel, 'access', 'nobody')->notice);

        self::assertSame([['ada@example.org', 'order.view', 'yes'], ['ada@example.org', 'order.refund', 'no']], array_column($this->rows($this->kernel, 'access', 'ada@example.org')->rows, 'cells'));
        self::assertCount(1, $this->rows($this->kernel, 'access', 'ada@example.org refund')->rows);
    }

    public function testWorkflowPagesAreActive(): void
    {
        self::assertInstanceOf(WorkflowPages::class, $this->kernel->getContainer()->get(WorkflowPages::class));
    }

    private function manager(): EntityManagerInterface
    {
        $doctrine = $this->kernel->getContainer()->get('doctrine');
        self::assertInstanceOf(ManagerRegistry::class, $doctrine);
        $manager = $doctrine->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());

        return $manager;
    }
}
