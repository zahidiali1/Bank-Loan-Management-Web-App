<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create loan_application, application_comment and collateral tables (Phase 5).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE loan_application (
            id UUID NOT NULL,
            customer_id UUID NOT NULL,
            loan_offer_id UUID NOT NULL,
            submitted_by_id UUID NOT NULL,
            reviewed_by_id UUID DEFAULT NULL,
            decided_by_id UUID DEFAULT NULL,
            reference VARCHAR(30) NOT NULL,
            requested_amount NUMERIC(14, 2) NOT NULL,
            requested_term_months SMALLINT NOT NULL,
            purpose VARCHAR(255) NOT NULL,
            monthly_income_snapshot NUMERIC(14, 2) NOT NULL,
            monthly_debts_snapshot NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            credit_score_snapshot SMALLINT DEFAULT NULL,
            status VARCHAR(30) DEFAULT \'DRAFT\' NOT NULL,
            analyst_recommendation VARCHAR(20) DEFAULT NULL,
            analyst_score SMALLINT DEFAULT NULL,
            decision_comment TEXT DEFAULT NULL,
            submitted_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            reviewed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            decided_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_loan_application_reference ON loan_application (reference)');
        $this->addSql('CREATE INDEX idx_loan_application_status ON loan_application (status)');
        $this->addSql('CREATE INDEX idx_loan_application_customer ON loan_application (customer_id)');
        $this->addSql('CREATE INDEX idx_loan_application_offer ON loan_application (loan_offer_id)');
        $this->addSql('CREATE INDEX idx_loan_application_submitted_by ON loan_application (submitted_by_id)');
        $this->addSql('CREATE INDEX idx_loan_application_created_at ON loan_application (created_at)');
        $this->addSql('ALTER TABLE loan_application ADD CONSTRAINT FK_loan_application_customer FOREIGN KEY (customer_id) REFERENCES customer (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE loan_application ADD CONSTRAINT FK_loan_application_offer FOREIGN KEY (loan_offer_id) REFERENCES loan_offer (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE loan_application ADD CONSTRAINT FK_loan_application_submitted_by FOREIGN KEY (submitted_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE loan_application ADD CONSTRAINT FK_loan_application_reviewed_by FOREIGN KEY (reviewed_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE loan_application ADD CONSTRAINT FK_loan_application_decided_by FOREIGN KEY (decided_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        foreach (['submitted_at', 'reviewed_at', 'decided_at', 'created_at', 'updated_at'] as $column) {
            $this->addSql("COMMENT ON COLUMN loan_application.$column IS '(DC2Type:datetimetz_immutable)'");
        }

        $this->addSql('CREATE TABLE application_comment (
            id UUID NOT NULL,
            application_id UUID NOT NULL,
            author_id UUID NOT NULL,
            body TEXT NOT NULL,
            type VARCHAR(30) DEFAULT \'COMMENT\' NOT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_application_comment_application_created ON application_comment (application_id, created_at)');
        $this->addSql('ALTER TABLE application_comment ADD CONSTRAINT FK_application_comment_application FOREIGN KEY (application_id) REFERENCES loan_application (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE application_comment ADD CONSTRAINT FK_application_comment_author FOREIGN KEY (author_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN application_comment.created_at IS '(DC2Type:datetimetz_immutable)'");

        $this->addSql('CREATE TABLE collateral (
            id UUID NOT NULL,
            customer_id UUID NOT NULL,
            application_id UUID NOT NULL,
            type VARCHAR(30) NOT NULL,
            description VARCHAR(255) NOT NULL,
            estimated_value NUMERIC(14, 2) NOT NULL,
            currency VARCHAR(3) DEFAULT \'MAD\' NOT NULL,
            status VARCHAR(20) DEFAULT \'PLEDGED\' NOT NULL,
            pledged_at DATE NOT NULL,
            released_at DATE DEFAULT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_collateral_application ON collateral (application_id)');
        $this->addSql('CREATE INDEX idx_collateral_customer ON collateral (customer_id)');
        $this->addSql('CREATE INDEX idx_collateral_status ON collateral (status)');
        $this->addSql('ALTER TABLE collateral ADD CONSTRAINT FK_collateral_customer FOREIGN KEY (customer_id) REFERENCES customer (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE collateral ADD CONSTRAINT FK_collateral_application FOREIGN KEY (application_id) REFERENCES loan_application (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN collateral.pledged_at IS '(DC2Type:date_immutable)'");
        $this->addSql("COMMENT ON COLUMN collateral.released_at IS '(DC2Type:date_immutable)'");
        $this->addSql("COMMENT ON COLUMN collateral.created_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN collateral.updated_at IS '(DC2Type:datetimetz_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE collateral');
        $this->addSql('DROP TABLE application_comment');
        $this->addSql('DROP TABLE loan_application');
    }
}
