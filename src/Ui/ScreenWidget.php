<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Ui;

use Jul6Art\LazySymfony\Browser\Browser;
use Symfony\Component\Tui\Render\RenderContext;
use Symfony\Component\Tui\Widget\AbstractWidget;

/**
 * The whole screen, in one widget: as little as possible of an experimental component.
 */
final class ScreenWidget extends AbstractWidget
{
    public function __construct(
        private readonly Browser $browser,
        private readonly Painter $painter,
        private readonly \Closure $height,
    ) {
    }

    #[\Override]
    public function render(RenderContext $context): array
    {
        $height = ($this->height)();

        return $this->painter->paint($this->browser, $context->getColumns(), \is_int($height) ? $height : $context->getRows());
    }
}
