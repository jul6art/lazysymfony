<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures\BrokenMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260301000000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'Cannot work';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE nowhere ADD color VARCHAR(20)');
    }
}
