<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create customer and loan_offer tables (Phase 3).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE customer (
            id UUID NOT NULL,
            created_by_id UUID NOT NULL,
            external_ref VARCHAR(30) DEFAULT NULL,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            email VARCHAR(180) DEFAULT NULL,
            phone VARCHAR(30) DEFAULT NULL,
            date_of_birth DATE NOT NULL,
            national_id VARCHAR(50) NOT NULL,
            address_line1 VARCHAR(255) NOT NULL,
            address_line2 VARCHAR(255) DEFAULT NULL,
            city VARCHAR(100) NOT NULL,
            country VARCHAR(100) NOT NULL,
            employment_status VARCHAR(30) NOT NULL,
            employer_name VARCHAR(150) DEFAULT NULL,
            monthly_income NUMERIC(14, 2) NOT NULL,
            monthly_debts NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            credit_score SMALLINT DEFAULT NULL,
            status VARCHAR(20) DEFAULT \'ACTIVE\' NOT NULL,
            notes TEXT DEFAULT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            archived_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_national_id ON customer (national_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_external_ref ON customer (external_ref)');
        $this->addSql('CREATE INDEX idx_customer_name ON customer (last_name, first_name)');
        $this->addSql('CREATE INDEX idx_customer_status ON customer (status)');
        $this->addSql('CREATE INDEX idx_customer_created_by ON customer (created_by_id)');
        $this->addSql('ALTER TABLE customer ADD CONSTRAINT FK_customer_created_by FOREIGN KEY (created_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN customer.date_of_birth IS '(DC2Type:date_immutable)'");
        $this->addSql("COMMENT ON COLUMN customer.created_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN customer.updated_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN customer.archived_at IS '(DC2Type:datetimetz_immutable)'");

        $this->addSql('CREATE TABLE loan_offer (
            id UUID NOT NULL,
            name VARCHAR(120) NOT NULL,
            slug VARCHAR(140) NOT NULL,
            type VARCHAR(30) NOT NULL,
            description TEXT DEFAULT NULL,
            annual_interest_rate NUMERIC(5, 2) NOT NULL,
            min_amount NUMERIC(14, 2) NOT NULL,
            max_amount NUMERIC(14, 2) NOT NULL,
            min_term_months SMALLINT NOT NULL,
            max_term_months SMALLINT NOT NULL,
            processing_fee_rate NUMERIC(5, 2) DEFAULT \'0.00\' NOT NULL,
            processing_fee_fixed NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            min_monthly_income NUMERIC(14, 2) DEFAULT NULL,
            max_debt_to_income_ratio NUMERIC(5, 2) DEFAULT NULL,
            min_credit_score SMALLINT DEFAULT NULL,
            min_age SMALLINT DEFAULT NULL,
            employment_required BOOLEAN DEFAULT FALSE NOT NULL,
            collateral_required BOOLEAN DEFAULT FALSE NOT NULL,
            is_active BOOLEAN DEFAULT TRUE NOT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_loan_offer_slug ON loan_offer (slug)');
        $this->addSql('CREATE INDEX idx_loan_offer_type_active ON loan_offer (type, is_active)');
        $this->addSql('CREATE INDEX idx_loan_offer_is_active ON loan_offer (is_active)');
        $this->addSql("COMMENT ON COLUMN loan_offer.created_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN loan_offer.updated_at IS '(DC2Type:datetimetz_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE loan_offer');
        $this->addSql('DROP TABLE customer');
    }
}
