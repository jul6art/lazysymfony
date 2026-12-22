<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Command;

use Jul6Art\LazySymfony\Panel\Action;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\Tone;
use Jul6Art\LazySymfony\Security\Redactor;

/**
 * What the console and the interface say to each other: one JSON object per line, marked with "lazysymfony".
 */
final class Wire
{
    /**
     * The error of a migration has to be readable in full.
     */
    private const int MESSAGE = 20_000;

    /**
     * @param array<string, mixed> $content
     */
    public static function encode(string $kind, array $content): string
    {
        return json_encode(['lazysymfony' => $kind] + $content, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function message(string $kind, string $message): string
    {
        return self::encode($kind, ['message' => self::text($message)]);
    }

    /**
     * What an action said, without its credentials.
     */
    public static function text(string $text): string
    {
        return Redactor::clean($text, self::MESSAGE);
    }

    /**
     * @return array<string, mixed>
     */
    public static function panel(PanelInterface $panel): array
    {
        return ['id' => $panel::id(), 'title' => $panel->title(), 'actions' => array_map(static fn (Action $action): array => [
            'id' => $action->id,
            'key' => $action->key,
            'label' => $action->label,
            'mutates' => $action->mutates,
            'irreversible' => $action->irreversible,
            'prompt' => $action->prompt,
        ], $panel->actions())];
    }

    /**
     * Credentials are removed here, before anything leaves the application, whoever wrote the panel.
     */
    public static function clean(PanelResult $result): PanelResult
    {
        return new PanelResult($result->columns, array_map(static fn (Row $row): Row => new Row(
            $row->id,
            array_map(self::cell(...), $row->cells),
            array_map(self::cell(...), $row->detail),
            $row->actions,
            $row->link,
            $row->tone,
        ), $result->rows), $result->truncated, null === $result->notice ? null : self::cell($result->notice));
    }

    /**
     * @return array<string, mixed>
     */
    public static function result(PanelResult $result): array
    {
        return ['columns' => $result->columns, 'truncated' => $result->truncated, 'notice' => $result->notice, 'rows' => array_map(static fn (Row $row): array => array_filter([
            'id' => $row->id,
            'cells' => $row->cells,
            'detail' => $row->detail,
            'actions' => $row->actions,
            'link' => $row->link,
            'tone' => Tone::Normal === $row->tone ? null : $row->tone->value,
        ], static fn (mixed $value): bool => null !== $value && [] !== $value), $result->rows)];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function readResult(array $data): PanelResult
    {
        $rows = [];
        foreach (\is_array($data['rows'] ?? null) ? $data['rows'] : [] as $row) {
            if (\is_array($row) && \is_string($row['id'] ?? null)) {
                $rows[] = new Row(
                    $row['id'],
                    array_values(self::texts($row['cells'] ?? null)),
                    self::texts($row['detail'] ?? null),
                    self::texts($row['actions'] ?? null),
                    \is_string($row['link'] ?? null) ? $row['link'] : null,
                    Tone::tryFrom(\is_string($row['tone'] ?? null) ? $row['tone'] : '') ?? Tone::Normal,
                );
            }
        }

        return new PanelResult(array_values(self::texts($data['columns'] ?? null)), $rows, true === ($data['truncated'] ?? null), \is_string($data['notice'] ?? null) ? $data['notice'] : null);
    }

    private static function cell(string $text): string
    {
        return Redactor::clean($text);
    }

    /**
     * @return array<string, string>
     */
    private static function texts(mixed $values): array
    {
        $texts = [];
        foreach (\is_array($values) ? $values : [] as $key => $value) {
            $texts[(string) $key] = \is_scalar($value) ? (string) $value : '';
        }

        return $texts;
    }
}
