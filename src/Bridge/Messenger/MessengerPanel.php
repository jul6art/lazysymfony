<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\Messenger;

use Jul6Art\LazySymfony\Command\CommandLauncher;
use Jul6Art\LazySymfony\Panel\Action;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\Tone;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;

/**
 * The class of a failed message and its error, never its content: that may be private.
 */
final readonly class MessengerPanel implements PanelInterface
{
    /**
     * @param ServiceProviderInterface<object>      $transports every receiver, under its name and its service id
     * @param ServiceProviderInterface<object>|null $failures   the failure transports, under their name
     */
    public function __construct(
        private ServiceProviderInterface $transports,
        private ?ServiceProviderInterface $failures,
        private CommandLauncher $commands,
    ) {
    }

    #[\Override]
    public static function id(): string
    {
        return 'messenger';
    }

    #[\Override]
    public function title(): string
    {
        return 'Messenger';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        $failures = array_keys($this->failures?->getProvidedServices() ?? []);
        $names = array_filter(array_keys($this->transports->getProvidedServices()), static fn (string $name): bool => !str_starts_with($name, 'messenger.transport.'));

        $rows = array_map($this->transport(...), $names, array_map(static fn (string $name): bool => \in_array($name, $failures, true), $names));
        $notice = [] === $failures ? 'No failure transport is configured: a message that keeps failing is lost.' : null;
        foreach ($failures as $name) {
            $receiver = $this->failures?->get($name);
            if (!$receiver instanceof ListableReceiverInterface) {
                $notice = \sprintf('The transport "%s" cannot list its messages: the failed ones are not shown.', $name);

                continue;
            }
            foreach ($receiver->all($query->limit + 1) as $envelope) {
                $rows[] = $this->message($name, $envelope);
            }
        }

        return PanelResult::of($query, ['Transport', 'Id', 'Message', 'Failed', 'Error'], $rows, $notice);
    }

    #[\Override]
    public function actions(): array
    {
        return [
            new Action('retry', 'r', 'retry', fn (string $row): string => $this->launch('messenger:failed:retry', $row)),
            new Action('remove', 'x', 'remove', fn (string $row): string => $this->launch('messenger:failed:remove', $row), irreversible: true),
        ];
    }

    private function transport(string $name, bool $failure): Row
    {
        $receiver = $this->transports->get($name);
        try {
            $count = $receiver instanceof MessageCountAwareInterface ? $receiver->getMessageCount() : null;
        } catch (\Throwable) {
            return new Row($name, [$name, '', 'unreachable', '', ''], tone: Tone::Bad);
        }

        return new Row($name, [$name, '', match (true) {
            null === $count => 'cannot count its messages',
            $failure => \sprintf('%d failed', $count),
            default => \sprintf('%d waiting', $count),
        }, '', ''], tone: $failure && $count > 0 ? Tone::Warning : Tone::Normal);
    }

    private function message(string $transport, Envelope $envelope): Row
    {
        $id = $envelope->last(TransportMessageIdStamp::class)?->getId();
        $id = \is_scalar($id) || $id instanceof \Stringable ? (string) $id : '';
        $class = $envelope->getMessage()::class;
        $short = ltrim(strrchr($class, '\\') ?: $class, '\\');
        $error = $envelope->last(ErrorDetailsStamp::class);
        $failedAt = $envelope->last(RedeliveryStamp::class)?->getRedeliveredAt()->format('Y-m-d H:i:s') ?? '';

        return new Row(self::rowId($transport, $id), [$transport, $id, $short, $failedAt, $error?->getExceptionMessage() ?? ''], array_filter([
            'Message' => $class,
            'Id' => $id,
            'Transport' => $transport,
            'Failed' => $failedAt,
            'Exception' => $error?->getExceptionClass() ?? '',
            'Error' => $error?->getExceptionMessage() ?? '',
        ], static fn (string $value): bool => '' !== $value), '' === $id ? [] : [
            'retry' => \sprintf('Handle the message %s (%s) again, now?', $id, $short),
            'remove' => \sprintf('Remove the message %s (%s) from "%s"? It cannot be undone.', $id, $short, $transport),
        ], tone: Tone::Bad);
    }

    private static function rowId(string $transport, string $id): string
    {
        return $transport.'/'.$id;
    }

    private function launch(string $command, string $row): string
    {
        [$transport, $id] = explode('/', $row, 2);

        return $this->commands->run($command, ['id' => [$id], '--transport' => $transport, '--force' => true]);
    }
}
