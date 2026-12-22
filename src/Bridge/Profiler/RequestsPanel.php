<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\Profiler;

use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\SourceLinker;
use Jul6Art\LazySymfony\Panel\Tone;
use Symfony\Component\HttpKernel\DataCollector\RequestDataCollector;
use Symfony\Component\HttpKernel\DataCollector\TimeDataCollector;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Symfony\Component\HttpKernel\Profiler\Profiler;
use Symfony\Component\VarDumper\Cloner\Data;

final readonly class RequestsPanel implements PanelInterface
{
    /**
     * Each one is a file to read and to decompress.
     */
    private const int LIMIT = 50;

    public function __construct(
        private Profiler $profiler,
        private SourceLinker $source,
    ) {
    }

    #[\Override]
    public static function id(): string
    {
        return 'requests';
    }

    #[\Override]
    public function title(): string
    {
        return 'Requests';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        $limit = min($query->limit, self::LIMIT);
        // A forwarded or an error page has a parent: it is a part of another request. A command is profiled too.
        $found = $this->profiler->find(null, null, $limit + 1, null, null, null, filter: static fn (array $summary): bool => '' === ($summary['parent'] ?? '') && 'request' === ($summary['virtual_type'] ?? 'request'));
        $rows = [];
        foreach (\array_slice($found, 0, $limit) as $summary) {
            $profile = \is_array($summary) && \is_string($summary['token'] ?? null) ? $this->profiler->loadProfile($summary['token']) : null;
            if ($profile instanceof Profile) {
                $rows[] = $this->row($profile);
            }
        }
        $result = PanelResult::of($query, ['Time', 'Method', 'Status', 'Duration', 'SQL', 'Path'], $rows, [] === $rows ? 'No request was profiled yet.' : null);

        return new PanelResult($result->columns, $result->rows, \count($found) > $limit, $result->notice);
    }

    #[\Override]
    public function actions(): array
    {
        return [];
    }

    private function row(Profile $profile): Row
    {
        $status = $profile->getStatusCode() ?? 0;
        $url = $profile->getUrl() ?? '';
        $path = (parse_url($url, \PHP_URL_PATH) ?: $url).(\is_string($parameters = parse_url($url, \PHP_URL_QUERY)) ? '?'.$parameters : '');
        $time = $profile->hasCollector('time') ? $profile->getCollector('time') : null;
        $duration = $time instanceof TimeDataCollector ? \sprintf('%d ms', $time->getDuration()) : '';
        $request = $profile->hasCollector('request') ? $profile->getCollector('request') : null;
        [$controller, $link] = $request instanceof RequestDataCollector ? $this->controller($request) : ['', null];

        return new Row($profile->getToken(), [
            date('H:i:s', $profile->getTime()),
            $profile->getMethod() ?? '',
            (string) $status,
            $duration,
            self::queries($profile),
            $path,
        ], array_filter([
            'Request' => $profile->getMethod().' '.$url,
            'Status' => (string) $status,
            'Date' => date(\DATE_ATOM, $profile->getTime()),
            'Duration' => $duration,
            'SQL queries' => self::queries($profile),
            'Route' => $request instanceof RequestDataCollector ? $request->getRoute() : '',
            'Controller' => $controller,
            'Profile' => $profile->getToken(),
        ], static fn (string $value): bool => '' !== $value), link: $link, tone: match (true) {
            $status >= 500 => Tone::Bad,
            $status >= 400 => Tone::Warning,
            default => Tone::Normal,
        });
    }

    /**
     * @return array{string, string|null}
     */
    private function controller(RequestDataCollector $request): array
    {
        $controller = $request->getController();
        if ($controller instanceof Data) {
            $controller = $controller->getValue(true);
        }
        if (\is_string($controller)) {
            return [$controller, $this->source->link($controller)];
        }
        if (!\is_array($controller) || !\is_string($controller['class'] ?? null)) {
            return ['', null];
        }

        $name = $controller['class'].(\is_string($controller['method'] ?? null) ? '::'.$controller['method'] : '');
        $link = \is_string($controller['file'] ?? null) && \is_int($controller['line'] ?? null) ? $this->source->at($controller['file'], $controller['line']) : null;

        return [$name, $link];
    }

    private static function queries(Profile $profile): string
    {
        $collector = $profile->hasCollector('db') ? $profile->getCollector('db') : null;

        return $collector instanceof DoctrineDataCollector ? (string) $collector->getQueryCount() : '';
    }
}
