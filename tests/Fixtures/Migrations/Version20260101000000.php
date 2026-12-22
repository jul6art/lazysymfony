<?php

declare(strict_types=1);

namespace Jul6Art\LazySymfony\Tests\Fixtures\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260101000000 extends AbstractMigration
{
    #[\Override]
    public function getDescription(): string
    {
        return 'The orders';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE toy (id INTEGER PRIMARY KEY)');
    }
}
