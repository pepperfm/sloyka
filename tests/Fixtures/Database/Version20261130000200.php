<?php

declare(strict_types=1);

namespace Example\Tasks\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/*
 * Подключается только в изолированной копии для проверки отката.
 */
final class Version20261130000200 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE rollback_probe (id bigint PRIMARY KEY)');
        $this->addSql("INSERT INTO tasks(title) VALUES ('before failure')");
        $this->addSql("INSERT INTO tasks(title) VALUES ('')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE rollback_probe');
    }
}
