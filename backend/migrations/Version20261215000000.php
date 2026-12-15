<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create app_user table for authentication, 2FA, and password reset (Phase 2).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE app_user (
            id UUID NOT NULL,
            email VARCHAR(180) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            role VARCHAR(40) NOT NULL,
            is_active BOOLEAN DEFAULT TRUE NOT NULL,
            totp_secret VARCHAR(255) DEFAULT NULL,
            is_two_factor_enabled BOOLEAN DEFAULT FALSE NOT NULL,
            password_reset_token_hash VARCHAR(255) DEFAULT NULL,
            password_reset_requested_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            last_login_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_app_user_email ON app_user (email)');
        $this->addSql('CREATE INDEX idx_app_user_role ON app_user (role)');
        $this->addSql('CREATE INDEX idx_app_user_is_active ON app_user (is_active)');
        $this->addSql('CREATE INDEX idx_app_user_password_reset_token_hash ON app_user (password_reset_token_hash)');
        $this->addSql("COMMENT ON COLUMN app_user.created_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN app_user.updated_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN app_user.last_login_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN app_user.password_reset_requested_at IS '(DC2Type:datetimetz_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE app_user');
    }
}
