<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Panel;

/**
 * A tab of the interface. Implement it in an application or in a bundle: autoconfiguration does the rest.
 *
 * It runs in the console of the application, in a process of its own: it may be slow or fail without freezing the
 * interface.
 */
interface PanelInterface
{
    /**
     * Lowercase letters, digits and dashes. It never changes: the command line uses it.
     */
    public static function id(): string;

    public function title(): string;

    /**
     * Never more rows than the limit of the query.
     */
    public function rows(PanelQuery $query): PanelResult;

    /**
     * What the keys of this panel do. A row says which ones apply to it: see {@see Row::$actions}.
     *
     * @return list<Action>
     */
    public function actions(): array;
}
