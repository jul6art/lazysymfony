<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\DoctrineMcp;

use Jul6Art\DoctrineMcp\Mapping\AssociationModel;
use Jul6Art\DoctrineMcp\Mapping\EntityModel;
use Jul6Art\DoctrineMcp\Mapping\FieldModel;
use Jul6Art\DoctrineMcp\Mapping\MappingReader;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\LazySymfony\Panel\SourceLinker;

final readonly class EntitiesPanel implements PanelInterface
{
    public function __construct(
        private MappingReader $mapping,
        private SourceLinker $source,
    ) {
    }

    #[\Override]
    public static function id(): string
    {
        return 'entities';
    }

    #[\Override]
    public function title(): string
    {
        return 'Entities';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        return PanelResult::of($query, ['Entity', 'Table', 'Fields', 'Relations'], array_map($this->row(...), $this->mapping->all()));
    }

    #[\Override]
    public function actions(): array
    {
        return [];
    }

    private function row(EntityModel $entity): Row
    {
        $detail = ['Entity' => $entity->class, 'Table' => $entity->table, 'Entity manager' => $entity->manager];
        foreach ($entity->fields as $field) {
            $detail[$field->property] = self::field($field);
        }
        foreach ($entity->associations as $association) {
            $detail[$association->property] = self::association($association);
        }

        return new Row(
            $entity->manager.'/'.$entity->class,
            [$entity->shortName(), $entity->table, (string) \count($entity->fields), implode(', ', array_map(static fn (AssociationModel $association): string => $association->property, $entity->associations))],
            $detail,
            link: null === $entity->file ? null : $this->source->at($entity->file, 1),
        );
    }

    private static function field(FieldModel $field): string
    {
        return $field->type.', column '.$field->column.($field->nullable ? ', nullable' : '');
    }

    private static function association(AssociationModel $association): string
    {
        return str_replace('_', ' ', $association->kind).' '.ltrim(strrchr($association->target, '\\') ?: $association->target, '\\');
    }
}
