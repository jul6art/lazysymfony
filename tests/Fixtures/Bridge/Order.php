<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures\Bridge;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_order')]
class Order
{
    #[ORM\Id, ORM\Column]
    public int $id = 0;

    #[ORM\Column(name: 'ttl', nullable: true)]
    public ?float $total = null;

    #[ORM\ManyToOne]
    public ?self $replaces = null;
}
