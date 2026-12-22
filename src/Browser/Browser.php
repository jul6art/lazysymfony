<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Browser;

use Jul6Art\LazySymfony\Command\Wire;
use Jul6Art\LazySymfony\Log\LogFile;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Runner\Answer;
use Jul6Art\LazySymfony\Runner\Backend;
use Jul6Art\LazySymfony\Runner\Call;

/**
 * The interface without its drawing: what a key does, and what is shown. It knows no terminal.
 */
final class Browser
{
    private const float REFRESH = 1.5;
    private const int TIMEOUT = 30;

    /**
     * A migration may be long, and stopping one halfway is worse than waiting.
     */
    private const int ACTION_TIMEOUT = 3600;

    /**
     * @var non-empty-list<Tab>
     */
    public private(set) array $tabs;

    public private(set) int $active = 0;

    public private(set) Mode $mode = Mode::Rows;

    /**
     * What is being typed: a search, a value, a confirmation.
     */
    public private(set) string $typed = '';

    public private(set) string $message = '';

    public private(set) int $scroll = 0;

    public private(set) int $level = 0;

    public private(set) string $environment = '';

    public private(set) bool $finished = false;

    /**
     * How many rows a page has. The drawing sets it.
     */
    public int $page = 10;

    private ?Command $command = null;
    private ?Row $target = null;
    private string $value = '';

    private ?Call $about = null;
    private ?Call $reading = null;
    private ?Tab $readingTab = null;
    private string $readingSearch = '';
    private ?Call $acting = null;
    private float $next = 0.0;
    private bool $known = false;
    private bool $leaving = false;

    public Tab $tab { get => $this->tabs[$this->active]; }

    /**
     * @var list<Row>
     */
    public array $rows {
        get => $this->tab->rows('logs' === $this->tab->id && $this->level > 0
            ? fn (Row $row): bool => (array_search($row->cells[1] ?? '', LogFile::LEVELS, true) ?: 0) >= $this->level
            : null);
    }

    public ?Row $row { get => $this->rows[$this->tab->index($this->rows)] ?? null; }

    /**
     * What to confirm.
     */
    public string $question {
        get => ($this->target->actions[$this->command->id ?? ''] ?? '')
            .(null === $this->command?->prompt ? '' : "\nNew value: ".$this->value)
            .(true === $this->command?->irreversible ? "\nType ".($this->target->id ?? '').' to confirm.' : '');
    }

    public ?string $prompt { get => $this->command?->prompt; }

    public bool $irreversible { get => true === $this->command?->irreversible; }

    public bool $acts { get => $this->acting instanceof Call; }

    /**
     * The actions of the selected row.
     *
     * @var list<Command>
     */
    public array $commands {
        get => array_values(array_filter($this->tab->commands, fn (Command $command): bool => isset($this->row->actions[$command->id])));
    }

    /**
     * @param \Closure(string): bool $open opens a URL outside of the terminal, false when it cannot
     */
    public function __construct(
        private readonly Backend $backend,
        private readonly LogFile $log,
        private readonly \Closure $open,
    ) {
        $this->tabs = [new Tab('logs', 'Logs')];
    }

    /**
     * Collects the answers and asks for what is due. To call often: it never waits.
     *
     * @return bool whether something changed
     */
    public function tick(float $now): bool
    {
        $changed = $this->readAnswers($now);

        if ('logs' === $this->tab->id && ($result = $this->log->read()) instanceof PanelResult) {
            $this->tab->result = $result;
            $changed = true;
        }

        if ($now < $this->next || $this->about instanceof Call || $this->acting instanceof Call) {
            return $changed;
        }
        if (!$this->known) {
            $this->about = $this->backend->start(['lazysymfony:about', '--json', '--no-interaction', '--no-ansi'], self::TIMEOUT);
        } elseif ('logs' !== $this->tab->id && !$this->reading instanceof Call) {
            $this->readingTab = $this->tab;
            $this->readingSearch = $this->tab->search;
            $this->reading = $this->backend->start(['lazysymfony:panel', '--json', '--search='.$this->tab->search, '--no-interaction', '--no-ansi', '--', $this->tab->id], self::TIMEOUT);
        }

        return $changed;
    }

    /**
     * Whether an answer is awaited.
     */
    public function busy(): bool
    {
        return $this->about instanceof Call || $this->reading instanceof Call || $this->acting instanceof Call;
    }

    /**
     * @param string $key "up", "enter", "ctrl+c"… or the character that was typed
     */
    public function key(string $key): void
    {
        if ('ctrl+c' === $key) {
            $this->leave();

            return;
        }
        $this->leaving = false;

        match ($this->mode) {
            Mode::Rows => $this->rowsKey($key),
            Mode::Detail, Mode::Help, Mode::Message => $this->textKey($key),
            Mode::Search => $this->searchKey($key),
            Mode::Prompt => $this->promptKey($key),
            Mode::Confirm => $this->confirmKey($key),
        };
    }

    public function close(): void
    {
        $this->about?->cancel();
        $this->reading?->cancel();
        $this->acting?->cancel();
    }

    /**
     * Leaving stops an action halfway: it has to be asked twice.
     */
    private function leave(): void
    {
        if ($this->acting instanceof Call && !$this->leaving) {
            $this->leaving = true;
            $this->message = 'Still running. Press Ctrl+C again to stop it halfway and leave.';
            $this->mode = Mode::Message;

            return;
        }
        $this->finished = true;
    }

    private function readAnswers(float $now): bool
    {
        $changed = false;
        if (($answer = $this->about?->answer()) instanceof Answer) {
            $this->about = null;
            $this->next = $now + self::REFRESH;
            $this->introduce($answer);
            $changed = true;
        }

        if (($answer = $this->reading?->answer()) instanceof Answer) {
            $this->reading = null;
            $tab = $this->readingTab;
            // Typed or changed meanwhile: ask again at once.
            $this->next = $tab === $this->tab && $this->readingSearch === $this->tab->search ? $now + self::REFRESH : 0.0;
            if ($tab instanceof Tab) {
                if ('panel' === $answer->kind) {
                    // Repaired: the panels may be others now.
                    $this->known = null === $tab->error;
                    $tab->result = Wire::readResult($answer->data);
                    $tab->error = null;
                } else {
                    $tab->error = $answer->message();
                }
            }
            $changed = true;
        }

        if (($answer = $this->acting?->answer()) instanceof Answer) {
            $this->acting = null;
            $this->next = 0.0;
            $this->message = ('error' === $answer->kind ? "It failed.\n\n" : '').($answer->message() ?: 'Done.');
            $this->mode = Mode::Message;
            $this->scroll = 0;
            $changed = true;
        }

        return $changed;
    }

    private function introduce(Answer $answer): void
    {
        if ('about' !== $answer->kind) {
            // Nothing is known of the application: the log is where to look.
            $this->tab->error = $answer->message();

            return;
        }

        $this->known = true;
        $this->environment = \is_string($answer->data['environment'] ?? null) ? $answer->data['environment'] : '';
        $known = array_column($this->tabs, null, 'id');
        $current = $this->tab->id;
        $tabs = [$known['logs'] ?? new Tab('logs', 'Logs')];
        $tabs[0]->error = null;
        foreach (\is_array($answer->data['panels'] ?? null) ? $answer->data['panels'] : [] as $panel) {
            if (!\is_array($panel) || !\is_string($panel['id'] ?? null) || !\is_string($panel['title'] ?? null)) {
                continue;
            }
            $commands = array_values(array_map(Command::read(...), array_filter(\is_array($panel['actions'] ?? null) ? $panel['actions'] : [], \is_array(...))));
            $tab = new Tab($panel['id'], $panel['title'], $commands);
            $tab->result = ($known[$tab->id] ?? null)?->result;
            $tab->search = ($known[$tab->id] ?? null)->search ?? '';
            $tabs[] = $tab;
        }
        $this->tabs = $tabs;
        $this->active = array_find_key($tabs, static fn (Tab $tab): bool => $tab->id === $current) ?? 0;
    }

    private function rowsKey(string $key): void
    {
        $rows = $this->rows;
        $index = $this->tab->index($rows);
        $move = match ($key) {
            'up', 'k' => $index - 1,
            'down', 'j' => $index + 1,
            'page_up' => $index - $this->page,
            'page_down', ' ' => $index + $this->page,
            'home', 'g' => 0,
            'end', 'G' => \count($rows) - 1,
            default => null,
        };
        if (null !== $move) {
            $this->tab->select($rows, $move);

            return;
        }

        match (true) {
            'q' === $key => $this->leave(),
            'tab' === $key, 'right' === $key => $this->go(($this->active + 1) % \count($this->tabs)),
            'shift+tab' === $key, 'left' === $key => $this->go(($this->active - 1 + \count($this->tabs)) % \count($this->tabs)),
            1 === preg_match('/^[1-9]$/', $key) => (int) $key <= \count($this->tabs) ? $this->go((int) $key - 1) : null,
            '?' === $key => $this->show(Mode::Help),
            '!' === $key => null === $this->tab->error ? null : $this->say($this->tab->error),
            '/' === $key => $this->type(Mode::Search, $this->tab->search),
            'escape' === $key => $this->search(''),
            'enter' === $key => $this->row instanceof Row ? $this->show(Mode::Detail) : null,
            'l' === $key && 'logs' === $this->tab->id => $this->level = ($this->level + 1) % \count(LogFile::LEVELS),
            default => $this->rowKey($key),
        };
    }

    private function textKey(string $key): void
    {
        $this->scroll = max(0, match ($key) {
            'up', 'k' => $this->scroll - 1,
            'down', 'j' => $this->scroll + 1,
            'page_up' => $this->scroll - $this->page,
            'page_down', ' ' => $this->scroll + $this->page,
            'home', 'g' => 0,
            default => $this->scroll,
        });

        if ($this->acting instanceof Call) {
            return;
        }
        if (\in_array($key, ['escape', 'enter', 'q', '?'], true)) {
            $this->mode = Mode::Rows;
        } elseif (Mode::Detail === $this->mode) {
            $this->rowKey($key);
        }
    }

    /**
     * What a key does to the selected row.
     */
    private function rowKey(string $key): void
    {
        $row = $this->row;
        if (!$row instanceof Row) {
            return;
        }
        if ('o' === $key) {
            if (null !== $row->link && !($this->open)($row->link)) {
                $this->say('This link could not be opened: '.$row->link);
            }

            return;
        }
        $command = array_find($this->commands, static fn (Command $command): bool => $command->key === $key);
        if (!$command instanceof Command) {
            return;
        }
        if ($command->mutates && 'dev' !== $this->environment) {
            $this->say(\sprintf('"%s" changes something: it is refused in the "%s" environment, it needs "dev".', $command->label, $this->environment));

            return;
        }

        $this->command = $command;
        $this->target = $row;
        $this->value = '';
        match (true) {
            null !== $command->prompt => $this->type(Mode::Prompt),
            $command->mutates => $this->type(Mode::Confirm),
            default => $this->act(),
        };
    }

    private function searchKey(string $key): void
    {
        if ('enter' === $key || 'escape' === $key) {
            $this->mode = Mode::Rows;
            if ('escape' === $key) {
                $this->search('');
            }
        } elseif (null !== $typed = $this->edit($key)) {
            $this->search($typed);
        }
    }

    private function promptKey(string $key): void
    {
        if ('escape' === $key) {
            $this->mode = Mode::Rows;
        } elseif ('enter' === $key) {
            $this->value = $this->typed;
            true === $this->command?->mutates ? $this->type(Mode::Confirm) : $this->act();
        } else {
            $this->edit($key);
        }
    }

    /**
     * Only one answer means yes.
     */
    private function confirmKey(string $key): void
    {
        if ($this->irreversible) {
            if ('escape' === $key || ('enter' === $key && $this->typed !== $this->target?->id)) {
                $this->say('Nothing was done.');
            } elseif ('enter' === $key) {
                $this->act();
            } else {
                $this->edit($key);
            }

            return;
        }

        'y' === $key ? $this->act() : $this->say('Nothing was done.');
    }

    private function act(): void
    {
        if (!$this->command instanceof Command || !$this->target instanceof Row) {
            return;
        }
        $this->acting = $this->backend->start([
            'lazysymfony:action', '--json', '--input='.$this->value,
            ...($this->command->mutates ? ['--yes'] : []),
            '--no-interaction', '--no-ansi', '--', $this->tab->id, $this->command->id, $this->target->id,
        ], self::ACTION_TIMEOUT);
        $this->say(ucfirst($this->command->label).': running…');
    }

    private function go(int $tab): void
    {
        if ($tab !== $this->active) {
            $this->active = $tab;
            $this->next = 0.0;
        }
    }

    private function show(Mode $mode): void
    {
        $this->mode = $mode;
        $this->scroll = 0;
    }

    private function say(string $message): void
    {
        $this->message = $message;
        $this->show(Mode::Message);
    }

    private function type(Mode $mode, string $text = ''): void
    {
        $this->mode = $mode;
        $this->typed = $text;
    }

    /**
     * @return string|null the text, when the key changed it
     */
    private function edit(string $key): ?string
    {
        if ('backspace' === $key) {
            return $this->typed = mb_substr($this->typed, 0, -1);
        }

        // A name of key is longer than a character. What is pasted keeps its spaces and loses its line breaks.
        return 1 === mb_strlen($key) || str_starts_with($key, "\0") ? $this->typed .= str_replace(["\0", "\r", "\n"], '', $key) : null;
    }

    private function search(string $search): void
    {
        if ($search !== $this->tab->search) {
            $this->tab->search = $search;
            $this->next = 0.0;
        }
    }
}
