<?php

declare(strict_types=1);

namespace M4\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130000100 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE m4_items (id bigint PRIMARY KEY, title text NOT NULL CHECK (char_length(title) > 0))');
        $this->addSql("INSERT INTO m4_items VALUES (1, 'seed')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE m4_items');
    }
}
