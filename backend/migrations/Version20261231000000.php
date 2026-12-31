<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create audit_log table for immutable audit tracking (Phase 9).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE audit_log (
            id UUID NOT NULL,
            actor_id UUID DEFAULT NULL,
            action VARCHAR(40) NOT NULL,
            entity_type VARCHAR(60) NOT NULL,
            entity_id VARCHAR(36) DEFAULT NULL,
            old_values JSONB DEFAULT NULL,
            new_values JSONB DEFAULT NULL,
            ip_address VARCHAR(45) DEFAULT NULL,
            user_agent VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_audit_log_actor_created ON audit_log (actor_id, created_at)');
        $this->addSql('CREATE INDEX idx_audit_log_entity ON audit_log (entity_type, entity_id)');
        $this->addSql('CREATE INDEX idx_audit_log_action ON audit_log (action)');
        $this->addSql('CREATE INDEX idx_audit_log_created ON audit_log (created_at)');
        $this->addSql('ALTER TABLE audit_log ADD CONSTRAINT FK_audit_log_actor FOREIGN KEY (actor_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN audit_log.old_values IS '(DC2Type:jsonb)'");
        $this->addSql("COMMENT ON COLUMN audit_log.new_values IS '(DC2Type:jsonb)'");
        $this->addSql("COMMENT ON COLUMN audit_log.created_at IS '(DC2Type:datetimetz_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE audit_log');
    }
}
