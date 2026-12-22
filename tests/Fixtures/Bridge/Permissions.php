<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures\Bridge;

use Jul6Art\AclBundle\Contract\PermissionCatalogInterface;

final class Permissions implements PermissionCatalogInterface
{
    #[\Override]
    public function all(): array
    {
        return ['order.view', 'order.refund'];
    }

    #[\Override]
    public function grouped(): array
    {
        return [];
    }

    #[\Override]
    public function defaults(): array
    {
        return [];
    }

    #[\Override]
    public function superAdminOnly(): array
    {
        return [];
    }
}
