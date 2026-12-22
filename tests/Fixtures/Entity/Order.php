<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'shop_order')]
class Order
{
    #[ORM\Id, ORM\Column]
    public int $id = 0;
}
