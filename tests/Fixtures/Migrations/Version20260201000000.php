<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260201000000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'The colors';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE toy ADD color VARCHAR(20)');
    }
}
