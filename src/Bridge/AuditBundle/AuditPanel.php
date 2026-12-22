<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\AuditBundle;

use Doctrine\Persistence\ManagerRegistry;
use Jul6Art\AuditBundle\Entity\AuditLog;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;

/**
 * Who wrote what. The names of the changed fields, never their values.
 */
final readonly class AuditPanel implements PanelInterface
{
    public function __construct(private ManagerRegistry $doctrine)
    {
    }

    #[\Override]
    public static function id(): string
    {
        return 'audit';
    }

    #[\Override]
    public function title(): string
    {
        return 'Audit';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        $rows = [];
        foreach ($this->classes() as $class) {
            foreach ($this->doctrine->getRepository($class)->findBy([], ['createdAt' => 'DESC'], $query->limit + 1) as $log) {
                $rows[] = self::row($class.'/'.implode('-', array_filter($this->doctrine->getManagerForClass($class)?->getClassMetadata($class)->getIdentifierValues($log) ?? [], \is_scalar(...))), $log);
            }
        }
        usort($rows, static fn (Row $a, Row $b): int => $b->cells[0] <=> $a->cells[0]);

        return PanelResult::of($query, ['Date', 'Action', 'Target', 'User', 'Fields'], $rows, [] === $rows ? 'Nothing was written to the audit trail yet.' : null);
    }

    #[\Override]
    public function actions(): array
    {
        return [];
    }

    /**
     * @return iterable<class-string<AuditLog>>
     */
    private function classes(): iterable
    {
        foreach ($this->doctrine->getManagers() as $manager) {
            foreach ($manager->getMetadataFactory()->getAllMetadata() as $metadata) {
                $class = $metadata->getName();
                if (is_subclass_of($class, AuditLog::class) && !new \ReflectionClass($class)->isAbstract()) {
                    yield $class;
                }
            }
        }
    }

    private static function row(string $id, AuditLog $log): Row
    {
        $target = trim($log->getTargetType().' '.$log->getTargetId());
        $user = (null === $log->getUserId() ? '' : '#'.$log->getUserId()).(null === $log->getImpersonatorId() ? '' : ' by #'.$log->getImpersonatorId());
        $fields = implode(', ', array_keys($log->getDiff() ?? []));
        $date = $log->getCreatedAt()->format('Y-m-d H:i:s');

        return new Row($id, [$date, $log->getAction(), $target, $user, $fields], array_filter([
            'Date' => $date,
            'Action' => $log->getAction(),
            'Target' => $target,
            'User' => $user,
            'Changed fields' => $fields,
        ], static fn (string $value): bool => '' !== $value));
    }
}
