<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Ui;

use Jul6Art\LazySymfony\Browser\Browser;
use Jul6Art\LazySymfony\Browser\Command;
use Jul6Art\LazySymfony\Browser\Mode;
use Jul6Art\LazySymfony\Browser\Tab;
use Jul6Art\LazySymfony\Log\LogFile;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\Tone;
use Symfony\Component\Tui\Ansi\AnsiUtils;

/**
 * Draws the browser as lines of text, exactly as many as the terminal has.
 */
final readonly class Painter
{
    /**
     * Tabs, two rules, titles, state and keys.
     */
    private const int FRAME = 6;

    /**
     * @param bool $colors bold and reverse stay without them: everything has to be readable in one color
     */
    public function __construct(private bool $colors = true)
    {
    }

    /**
     * @return list<string>
     */
    public function paint(Browser $browser, int $width, int $height): array
    {
        $width = max(20, $width);
        $body = max(1, $height - self::FRAME);
        $browser->page = $body;

        [$title, $lines] = match ($browser->mode) {
            Mode::Detail => ['Detail', $this->page($this->detail($browser->row, $width), $browser->scroll, $body)],
            Mode::Help => ['Keys', $this->page($this->help($browser), $browser->scroll, $body)],
            Mode::Message => ['Message', $this->page(self::wrap($browser->message, $width - 1), $browser->scroll, $body)],
            Mode::Prompt => [self::plain($browser->prompt ?? ''), ['', ' > '.self::plain($browser->typed).'_']],
            Mode::Confirm => ['Please confirm', ['', ...self::wrap($browser->question, $width - 1), '', $browser->irreversible ? ' > '.self::plain($browser->typed).'_' : ' y: yes    any other key: no']],
            default => $this->table($browser, $width, $body),
        };

        $rule = $this->style('90', str_repeat('─', $width));
        $screen = [
            $this->tabs($browser, $width),
            $rule,
            $this->style('1', self::fit($title, $width)),
            ...array_map(static fn (string $line): string => self::fit($line, $width), array_pad(\array_slice($lines, 0, $body), $body, '')),
            $rule,
            $this->state($browser, $width),
            $this->style('90', self::fit($this->keys($browser), $width)),
        ];

        return \array_slice($screen, 0, max(1, $height));
    }

    private function tabs(Browser $browser, int $width): string
    {
        $labels = array_map(static fn (int $index, Tab $tab): string => $index === $browser->active ? \sprintf('[%d %s]', $index + 1, self::plain($tab->title)) : \sprintf(' %d %s ', $index + 1, self::plain($tab->title)), array_keys($browser->tabs), $browser->tabs);
        // Too many for the width: start further, the active one has to be there.
        $first = 0;
        while ($first < $browser->active && AnsiUtils::visibleWidth(implode('', \array_slice($labels, $first, $browser->active - $first + 1))) > $width - 2) {
            ++$first;
        }
        $line = $first > 0 ? '‹' : '';
        $used = AnsiUtils::visibleWidth($line);
        foreach (\array_slice($labels, $first, preserve_keys: true) as $index => $label) {
            $size = AnsiUtils::visibleWidth($label);
            if ($used + $size > $width - 1) {
                $line .= $used < $width ? '›' : '';
                break;
            }
            $line .= $index === $browser->active ? $this->style('1;36', $label) : $label;
            $used += $size;
        }

        return $line;
    }

    /**
     * @return array{string, list<string>}
     */
    private function table(Browser $browser, int $width, int $body): array
    {
        $rows = $browser->rows;
        $columns = $browser->tab->result->columns ?? [];
        $selected = $browser->tab->index($rows);
        $first = max(0, min($selected - intdiv($body, 2), \count($rows) - $body));
        $shown = \array_slice($rows, $first, $body, true);
        $widths = self::widths($columns, $shown, $width - 2);

        $lines = [];
        foreach ($shown as $index => $row) {
            $line = ($index === $selected ? '› ' : '  ').self::cells($row->cells, $widths);
            $lines[] = $index === $selected ? $this->style('7', self::fit($line, $width, true)) : $this->style(match ($row->tone) {
                Tone::Good => '32',
                Tone::Warning => '33',
                Tone::Bad => '31',
                Tone::Muted => '90',
                Tone::Normal => '',
            }, $line);
        }
        if ([] === $rows) {
            $notice = $browser->tab->result?->notice;
            $lines = ['', ...self::wrap(match (true) {
                null !== $browser->tab->error => $browser->tab->error,
                !$browser->tab->result instanceof PanelResult => 'Loading…',
                null !== $notice => $notice,
                '' !== $browser->tab->search => 'Nothing matches "'.$browser->tab->search.'".',
                default => 'Nothing here.',
            }, $width - 1)];
        }

        return ['  '.self::cells($columns, $widths), $lines];
    }

    private function state(Browser $browser, int $width): string
    {
        $tab = $browser->tab;
        if (Mode::Search === $browser->mode) {
            return self::fit('Search: '.self::plain($browser->typed).'_', $width);
        }
        if (null !== $tab->error) {
            return $this->style('1;31', self::fit(($tab->result instanceof PanelResult ? 'ERROR, the rows are OLD ' : 'ERROR ').self::plain($tab->error), $width));
        }

        $count = \count($browser->rows);
        $parts = [
            '' === $browser->environment ? null : $browser->environment,
            1 === $count ? '1 row' : $count.' rows',
            true === $tab->result?->truncated ? 'more exist: search' : null,
            '' === $tab->search ? null : 'search: '.self::plain($tab->search),
            'logs' === $tab->id && $browser->level > 0 ? 'from '.LogFile::LEVELS[$browser->level] : null,
            0 === $count || null === $tab->result?->notice ? null : self::plain($tab->result->notice),
        ];

        return self::fit(implode(' · ', array_filter($parts, static fn (?string $part): bool => null !== $part)), $width);
    }

    private function keys(Browser $browser): string
    {
        return match ($browser->mode) {
            Mode::Rows => implode('  ', array_filter([
                ...array_map(static fn (Command $command): string => $command->key.' '.self::plain($command->label), $browser->commands),
                null === $browser->row?->link ? '' : 'o open',
                'logs' === $browser->tab->id ? 'l level' : '',
                null === $browser->tab->error ? '' : '! whole error',
                '⏎ detail  / search  ⇥ next  ? keys  q quit',
            ])),
            Mode::Search => '⏎ keep  esc clear',
            Mode::Prompt => '⏎ next  esc cancel',
            Mode::Confirm => $browser->irreversible ? '⏎ confirm  esc cancel' : 'y yes  n no',
            Mode::Message => $browser->acts ? '↑↓ scroll' : '↑↓ scroll  esc back',
            default => '↑↓ scroll  esc back',
        };
    }

    /**
     * @return list<string>
     */
    private function help(Browser $browser): array
    {
        $keys = [
            '↑ ↓  j k' => 'move',
            'PgUp PgDn' => 'move by a page',
            'g G' => 'first, last',
            'Enter' => 'detail of the row',
            'Tab  ← →  1-9' => 'change panel',
            '/' => 'search, Esc clears it',
            'o' => 'open the source in the editor, when the row has one',
            '!' => 'whole text of the last error',
            'q  Ctrl+C' => 'quit',
        ];
        if ('logs' === $browser->tab->id) {
            $keys['l'] = 'lowest level shown';
        }
        foreach ($browser->tab->commands as $command) {
            $keys[$command->key] = self::plain($command->label).($command->mutates ? ', after a confirmation' : '');
        }

        return array_map(static fn (int|string $key, string $does): string => ' '.AnsiUtils::truncateToWidth((string) $key, 16, '', true).$does, array_keys($keys), $keys);
    }

    /**
     * @return list<string>
     */
    private function detail(?Row $row, int $width): array
    {
        $lines = [];
        foreach ($row->detail ?? [] as $label => $text) {
            $lines[] = $this->style('1', self::fit(' '.self::plain((string) $label), $width));
            array_push($lines, ...array_map(static fn (string $line): string => '  '.$line, self::wrap($text, $width - 3)));
        }

        return [] === $lines ? [' '.self::plain(implode('  ', $row->cells ?? []))] : $lines;
    }

    /**
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private function page(array $lines, int $scroll, int $body): array
    {
        return \array_slice($lines, min($scroll, max(0, \count($lines) - $body)), $body);
    }

    /**
     * @param list<string>    $columns
     * @param array<int, Row> $rows
     *
     * @return list<int>
     */
    private static function widths(array $columns, array $rows, int $width): array
    {
        $widths = array_map(static fn (int $index): int => max(array_map(static fn (string $text): int => AnsiUtils::visibleWidth(self::plain($text)), [$columns[$index], ...array_map(static fn (Row $row): string => $row->cells[$index] ?? '', array_values($rows))])), array_keys($columns));
        $room = $width - 2 * max(0, \count($widths) - 1);
        // The widest column gives way first, so that the short ones stay whole.
        while ([] !== $widths && array_sum($widths) > $room && max($widths) > 3) {
            $widest = array_search(max($widths), $widths, true);
            --$widths[$widest];
        }

        return array_values($widths);
    }

    /**
     * @param list<string> $cells
     * @param list<int>    $widths
     */
    private static function cells(array $cells, array $widths): string
    {
        return rtrim(implode('  ', array_map(static fn (int $width, int $index): string => AnsiUtils::truncateToWidth(self::plain($cells[$index] ?? ''), $width, '…', true), $widths, array_keys($widths))));
    }

    /**
     * @return list<string>
     */
    private static function wrap(string $text, int $width): array
    {
        $lines = [];
        foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
            $line = rtrim(self::plain($line));
            do {
                $part = AnsiUtils::sliceByColumn($line, 0, $width, true);
                $break = \strlen($part) < \strlen($line) ? strrpos($part, ' ') : false;
                // A word longer than the line is cut.
                if (false !== $break && $break > \strlen($part) / 2) {
                    $part = substr($part, 0, $break + 1);
                }
                $lines[] = ' '.rtrim($part);
                $line = '' === $part ? '' : substr($line, \strlen($part));
            } while ('' !== $line);
        }

        return $lines;
    }

    /**
     * What the application wrote must not drive the terminal: a log may contain escape sequences.
     */
    private static function plain(string $text): string
    {
        return preg_replace('/\p{C}/u', ' ', mb_scrub($text)) ?? '';
    }

    private static function fit(string $line, int $width, bool $pad = false): string
    {
        return AnsiUtils::truncateToWidth($line, $width, '…', $pad);
    }

    private function style(string $code, string $text): string
    {
        $code = $this->colors ? $code : implode(';', array_intersect(explode(';', $code), ['1', '7']));

        return '' === $code || '' === $text ? $text : "\x1b[".$code.'m'.$text."\x1b[0m";
    }
}
