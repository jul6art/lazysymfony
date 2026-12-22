<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\Scheduler;

use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;

final readonly class SchedulerPanel implements PanelInterface
{
    /**
     * @param ServiceProviderInterface<ScheduleProviderInterface> $schedules
     */
    public function __construct(private ServiceProviderInterface $schedules)
    {
    }

    #[\Override]
    public static function id(): string
    {
        return 'scheduler';
    }

    #[\Override]
    public function title(): string
    {
        return 'Scheduler';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        $now = new \DateTimeImmutable();
        $rows = [];
        foreach (array_keys($this->schedules->getProvidedServices()) as $name) {
            foreach ($this->schedules->get($name)->getSchedule()->getRecurringMessages() as $message) {
                $rows[] = self::row($name, $message, $now);
            }
        }
        // Without a next run, a task is over: last.
        usort($rows, static fn (Row $a, Row $b): int => ($a->cells[0] ?: '~') <=> ($b->cells[0] ?: '~'));

        return PanelResult::of($query, ['Next run', 'Schedule', 'Trigger', 'Task'], $rows, [] === $rows ? 'Nothing is scheduled.' : 'Computed from now: the schedule of a running worker may differ by one run.');
    }

    #[\Override]
    public function actions(): array
    {
        return [];
    }

    private static function row(string $schedule, RecurringMessage $message, \DateTimeImmutable $now): Row
    {
        $trigger = $message->getTrigger();
        $provider = $message->getProvider();
        $task = $provider instanceof \Stringable ? (string) $provider : $provider->getId();
        $next = $trigger->getNextRunDate($now)?->format('Y-m-d H:i:s') ?? '';

        return new Row($schedule.'/'.$message->getId(), [$next, $schedule, (string) $trigger, $task], [
            'Task' => $task,
            'Schedule' => $schedule,
            'Trigger' => (string) $trigger,
            'Next run' => '' === $next ? 'never' : $next,
        ]);
    }
}
