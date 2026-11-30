<?php

declare(strict_types=1);

namespace M4\Failure;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130000200 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE m4_failed (id bigint PRIMARY KEY)');
        $this->addSql("INSERT INTO m4_items VALUES (2, 'before failure')");
        $this->addSql("INSERT INTO m4_items VALUES (3, '')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE m4_failed');
    }
}
