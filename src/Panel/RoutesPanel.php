<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

use Jul6Art\LazySymfony\Bridge\DevTools\WorkflowPages;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

final readonly class RoutesPanel implements PanelInterface
{
    public function __construct(
        private ?RouterInterface $router,
        private SourceLinker $source,
        private ?WorkflowPages $workflows = null,
    ) {
    }

    #[\Override]
    public static function id(): string
    {
        return 'routes';
    }

    #[\Override]
    public function title(): string
    {
        return 'Routes';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        return PanelResult::of($query, ['Name', 'Methods', 'Path', 'Controller'], $this->all(), $this->router instanceof RouterInterface ? null : 'This application has no router.');
    }

    #[\Override]
    public function actions(): array
    {
        return $this->workflows instanceof WorkflowPages
            ? [new Action('workflow', 'w', 'workflow page', fn (string $name): string => $this->workflows->of($name, $this->source->file($this->controller($name))), mutates: false)]
            : [];
    }

    /**
     * @return iterable<Row>
     */
    private function all(): iterable
    {
        foreach ($this->router?->getRouteCollection()->all() ?? [] as $name => $route) {
            $methods = implode('|', $route->getMethods()) ?: 'ANY';
            $controller = self::name($route);

            yield new Row($name, [$name, $methods, $route->getPath(), $controller], array_filter([
                'Name' => $name,
                'Path' => $route->getPath(),
                'Methods' => $methods,
                'Controller' => $controller,
                'Host' => $route->getHost(),
                'Schemes' => implode('|', $route->getSchemes()),
                'Requirements' => self::list($route->getRequirements()),
                'Defaults' => self::list(array_diff_key($route->getDefaults(), ['_controller' => true])),
                'Condition' => $route->getCondition(),
            ], static fn (string $value): bool => '' !== $value), $this->workflows instanceof WorkflowPages ? ['workflow' => ''] : [], $this->source->link($controller));
        }
    }

    private function controller(string $name): string
    {
        $route = $this->router?->getRouteCollection()->get($name);

        return $route instanceof Route ? self::name($route) : '';
    }

    private static function name(Route $route): string
    {
        $controller = $route->getDefault('_controller');

        return match (true) {
            \is_string($controller) => $controller,
            \is_array($controller) && \is_string($controller[0] ?? null) && \is_string($controller[1] ?? null) => $controller[0].'::'.$controller[1],
            default => '',
        };
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private static function list(array $values): string
    {
        return implode(', ', array_map(static fn (int|string $key, mixed $value): string => $key.'='.(\is_string($value) ? $value : json_encode($value, \JSON_UNESCAPED_SLASHES | \JSON_PARTIAL_OUTPUT_ON_ERROR)), array_keys($values), $values));
    }
}
