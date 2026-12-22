<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

/**
 * The last word on an action. The interface asks for a confirmation; this is what refuses.
 */
final readonly class ActionRunner
{
    public function __construct(
        private PanelRegistry $panels,
        private string $environment,
    ) {
    }

    public function run(string $panelId, string $actionId, string $rowId, string $input = '', bool $confirmed = false): string
    {
        $panel = $this->panels->get($panelId);
        $action = array_find($panel->actions(), static fn (Action $action): bool => $action->id === $actionId)
            ?? throw new \InvalidArgumentException(\sprintf('The panel "%s" has no action "%s".', $panelId, $actionId));

        if ($action->mutates && 'dev' !== $this->environment) {
            throw new \LogicException(\sprintf('"%s" changes something: it is refused in the "%s" environment, it needs "dev".', $action->label, $this->environment));
        }

        // Read again: what the screen showed may be gone.
        $row = array_find($panel->rows(new PanelQuery())->rows, static fn (Row $row): bool => $row->id === $rowId);
        if (!$row instanceof Row || !isset($row->actions[$actionId])) {
            throw new \InvalidArgumentException(\sprintf('"%s" does not apply to "%s", or no longer does.', $action->label, $rowId));
        }
        if ($action->mutates && !$confirmed) {
            throw new \InvalidArgumentException($row->actions[$actionId].' Nothing was done: confirm with --yes.');
        }

        return ($action->run)($rowId, $input);
    }
}
