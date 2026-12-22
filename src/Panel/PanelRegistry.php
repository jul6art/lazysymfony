<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

final readonly class PanelRegistry
{
    /**
     * @var array<string, PanelInterface>
     */
    private array $panels;

    /**
     * @param iterable<PanelInterface> $panels
     */
    public function __construct(iterable $panels)
    {
        $byId = [];
        foreach ($panels as $panel) {
            $id = $panel::id();
            if (1 !== preg_match('/^[a-z][a-z0-9-]*$/', $id)) {
                throw new \LogicException(\sprintf('The id "%s" of the panel %s must be made of lowercase letters, digits and dashes.', $id, $panel::class));
            }
            if (isset($byId[$id])) {
                throw new \LogicException(\sprintf('The panels %s and %s have the same id "%s".', $byId[$id]::class, $panel::class, $id));
            }
            $byId[$id] = $panel;
        }
        $this->panels = $byId;
    }

    /**
     * @return array<string, PanelInterface>
     */
    public function all(): array
    {
        return $this->panels;
    }

    public function get(string $id): PanelInterface
    {
        return $this->panels[$id] ?? throw new \InvalidArgumentException(\sprintf('There is no panel "%s". Available: %s.', $id, implode(', ', array_keys($this->panels)) ?: 'none'));
    }
}
