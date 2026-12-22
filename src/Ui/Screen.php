<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Ui;

use Jul6Art\LazySymfony\Browser\Browser;
use Revolt\EventLoop;
use Symfony\Component\Tui\Event\InputEvent;
use Symfony\Component\Tui\Event\TickEvent;
use Symfony\Component\Tui\Input\KeyParser;
use Symfony\Component\Tui\Terminal\TerminalInterface;
use Symfony\Component\Tui\Tui;

/**
 * Puts the browser in a terminal, and gives the terminal back as it was.
 */
final readonly class Screen
{
    public Tui $tui;

    private ScreenWidget $widget;

    public function __construct(
        private Browser $browser,
        Painter $painter = new Painter(),
        ?TerminalInterface $terminal = null,
        private KeyParser $keys = new KeyParser(),
    ) {
        $this->tui = new Tui(terminal: $terminal);
        $this->widget = new ScreenWidget($browser, $painter, fn (): int => $this->tui->getTerminal()->getRows());
        $this->tui->add($this->widget);
        $this->tui->addListener($this->input(...));
        $this->tui->onTick(function (TickEvent $event): ?bool {
            if ($this->browser->tick(microtime(true))) {
                $this->widget->invalidate();
            }

            // Null: ticks four times per second, enough when nothing is awaited.
            return $this->browser->busy() ? true : null;
        });
    }

    public function run(): void
    {
        $signals = [];
        if (\function_exists('pcntl_signal')) {
            foreach ([\SIGTERM, \SIGHUP, \SIGINT] as $signal) {
                $signals[] = EventLoop::unreference(EventLoop::onSignal($signal, fn () => $this->tui->stop()));
            }
        }

        try {
            // Full-screen: what was in the terminal comes back at the end.
            $this->tui->getTerminal()->write("\x1b[?1049h\x1b[H");
            $this->tui->run();
        } finally {
            $this->tui->getTerminal()->write("\x1b[?1049l");
            array_map(EventLoop::cancel(...), $signals);
            $this->browser->close();
        }
    }

    private function input(InputEvent $event): void
    {
        $event->stopPropagation();
        foreach ($this->read($event->getData()) as $key) {
            $this->browser->key($key);
        }
        if ($this->browser->finished) {
            $this->tui->stop();

            return;
        }
        $this->widget->invalidate();
        $this->tui->requestRender();
    }

    /**
     * @return iterable<string>
     */
    private function read(string $data): iterable
    {
        // Marked, so that what is pasted is never taken as a list of keys.
        if (str_starts_with($data, "\x1b[200~")) {
            yield "\0".str_replace(["\x1b[200~", "\x1b[201~", "\0"], '', $data);

            return;
        }
        if ($this->keys->isKeyRelease($data)) {
            return;
        }
        $printable = $this->keys->decodePrintable($data);
        if (null !== $printable) {
            yield $printable;

            return;
        }
        // Letters typed fast arrive together.
        if (1 === preg_match('/^[^\p{C}]+$/u', $data)) {
            yield from mb_str_split($data);

            return;
        }
        $key = $this->keys->parse($data)['key'] ?? null;
        if (null !== $key) {
            yield 'space' === $key ? ' ' : $key;
        }
    }
}
