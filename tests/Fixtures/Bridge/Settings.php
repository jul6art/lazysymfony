<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures\Bridge;

use Jul6Art\SettingBundle\Definition\SettingDefinition;
use Jul6Art\SettingBundle\Definition\SettingDefinitionProviderInterface;
use Jul6Art\SettingBundle\Definition\SettingType;

final class Settings implements SettingDefinitionProviderInterface
{
    #[\Override]
    public function definitions(): iterable
    {
        yield new SettingDefinition('invoice.lifetime_days', SettingType::Int, 7, ['user'], min: 1, max: 30);
        yield new SettingDefinition('gateway.api_key', SettingType::Text, 'hunter2', ['user']);
    }
}
