<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Integration;

/**
 * What IntegrationPass decided when the container was compiled.
 */
final readonly class IntegrationReport
{
    /**
     * @var list<Integration>
     */
    public array $integrations;

    /**
     * @param list<array{name: string, package: string, bundle: string|null, service: string|null, adds: string, state: string}> $integrations
     */
    public function __construct(array $integrations)
    {
        $this->integrations = array_map(Integration::fromArray(...), $integrations);
    }
}
