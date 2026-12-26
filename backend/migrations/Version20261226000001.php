<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add currency column to loan_application.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE loan_application ADD currency VARCHAR(3) DEFAULT 'MAD' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE loan_application DROP currency');
    }
}
