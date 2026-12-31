<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace TOTP secret with hashed email two-factor challenges.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP COLUMN totp_secret');
        $this->addSql('CREATE TABLE two_factor_challenge (
            id UUID NOT NULL,
            user_id UUID NOT NULL,
            purpose VARCHAR(20) NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            attempts SMALLINT DEFAULT 0 NOT NULL,
            max_attempts SMALLINT DEFAULT 5 NOT NULL,
            expires_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            consumed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_two_factor_challenge_user_purpose ON two_factor_challenge (user_id, purpose, created_at)');
        $this->addSql('CREATE INDEX idx_two_factor_challenge_expires ON two_factor_challenge (expires_at)');
        $this->addSql('ALTER TABLE two_factor_challenge ADD CONSTRAINT FK_two_factor_challenge_user FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN two_factor_challenge.expires_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN two_factor_challenge.consumed_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN two_factor_challenge.created_at IS '(DC2Type:datetimetz_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE two_factor_challenge');
        $this->addSql('ALTER TABLE app_user ADD totp_secret VARCHAR(255) DEFAULT NULL');
    }
}
