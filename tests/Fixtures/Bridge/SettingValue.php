<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures\Bridge;

use Doctrine\ORM\Mapping as ORM;
use Jul6Art\SettingBundle\Doctrine\AbstractSettingValue;

#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['setting_key', 'level', 'subject'])]
class SettingValue extends AbstractSettingValue
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
}
