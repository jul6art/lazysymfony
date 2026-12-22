<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Bridge\SettingBundle;

use Jul6Art\LazySymfony\Command\CommandLauncher;
use Jul6Art\LazySymfony\Panel\Action;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;
use Jul6Art\SettingBundle\Resolver\ResolvedSetting;
use Jul6Art\SettingBundle\Resolver\SettingResolver;
use Jul6Art\SettingBundle\Scope\SettingContext;

/**
 * The values of the installation: what the narrower levels start from.
 */
final readonly class SettingsPanel implements PanelInterface
{
    public function __construct(
        private SettingResolver $settings,
        private CommandLauncher $commands,
    ) {
    }

    #[\Override]
    public static function id(): string
    {
        return 'settings';
    }

    #[\Override]
    public function title(): string
    {
        return 'Settings';
    }

    #[\Override]
    public function rows(PanelQuery $query): PanelResult
    {
        return PanelResult::of($query, ['Setting', 'Value', 'From', 'Type'], array_map(self::row(...), $this->settings->resolveAll(SettingContext::global())));
    }

    #[\Override]
    public function actions(): array
    {
        return [new Action('set', 'e', 'edit', fn (string $key, string $value): string => $this->commands->run('setting:set', ['key' => $key, 'value' => $value]), prompt: 'New value, as JSON or as a plain text')];
    }

    private static function row(ResolvedSetting $setting): Row
    {
        $definition = $setting->definition;
        // The name is all there is to tell a secret by.
        $value = 1 === preg_match('/password|secret|token|key$/', $definition->key)
            ? '***'
            : json_encode($setting->value(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
        $from = $setting->source() ?? 'default';

        return new Row($definition->key, [$definition->key, $value, $from, $definition->type->value], array_filter([
            'Setting' => $definition->key,
            'Value' => $value,
            'From' => 'default' === $from ? 'the default, in the code' : $from,
            'Type' => $definition->type->value,
            'Choices' => implode(', ', $definition->choices),
            'Can also be set by' => implode(', ', $definition->levels),
        ], static fn (string $value): bool => '' !== $value), ['set' => \sprintf('Change "%s" for the whole installation?', $definition->key)]);
    }
}
