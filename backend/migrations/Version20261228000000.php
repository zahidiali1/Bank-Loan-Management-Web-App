<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add loan offer currency and user interface settings, profile picture and phone.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE loan_offer ADD currency VARCHAR(3) DEFAULT 'MAD' NOT NULL");
        $this->addSql('ALTER TABLE app_user ADD phone VARCHAR(40) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD profile_picture VARCHAR(255) DEFAULT NULL');
        $this->addSql("ALTER TABLE app_user ADD language VARCHAR(15) DEFAULT 'en' NOT NULL");
        $this->addSql("ALTER TABLE app_user ADD display_currency VARCHAR(3) DEFAULT 'MAD' NOT NULL");
        $this->addSql("ALTER TABLE app_user ADD notification_channel VARCHAR(10) DEFAULT 'IN_APP' NOT NULL");
        $this->addSql(<<<'SQL'
            UPDATE app_user
            SET phone = CASE email
                WHEN 'admin@bank.local' THEN '+212600000010'
                WHEN 'manager@bank.local' THEN '+212600000011'
                WHEN 'analyst@bank.local' THEN '+212600000012'
                WHEN 'officer@bank.local' THEN '+212600000013'
                ELSE phone
            END
            WHERE phone IS NULL
              AND email IN ('admin@bank.local', 'manager@bank.local', 'analyst@bank.local', 'officer@bank.local')
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP phone');
        $this->addSql('ALTER TABLE app_user DROP profile_picture');
        $this->addSql('ALTER TABLE app_user DROP language');
        $this->addSql('ALTER TABLE app_user DROP display_currency');
        $this->addSql('ALTER TABLE app_user DROP notification_channel');
        $this->addSql('ALTER TABLE loan_offer DROP currency');
    }
}
