<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create notification table for in-app notifications, email delivery and reminders (Phase 7).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE notification (
            id UUID NOT NULL,
            recipient_id UUID NOT NULL,
            type VARCHAR(50) NOT NULL,
            title VARCHAR(160) NOT NULL,
            message TEXT NOT NULL,
            related_entity_type VARCHAR(60) DEFAULT NULL,
            related_entity_id UUID DEFAULT NULL,
            channel VARCHAR(20) DEFAULT \'IN_APP\' NOT NULL,
            is_read BOOLEAN DEFAULT false NOT NULL,
            read_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            email_sent_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_notification_recipient_read_created ON notification (recipient_id, is_read, created_at)');
        $this->addSql('CREATE INDEX idx_notification_type ON notification (type)');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_notification_recipient FOREIGN KEY (recipient_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN notification.read_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN notification.email_sent_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN notification.created_at IS '(DC2Type:datetimetz_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE notification');
    }
}
