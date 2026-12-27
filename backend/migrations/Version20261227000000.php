<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create loan, installment, repayment and repayment_allocation tables and link collateral to loan (Phase 6).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE loan (
            id UUID NOT NULL,
            application_id UUID NOT NULL,
            customer_id UUID NOT NULL,
            loan_offer_id UUID NOT NULL,
            disbursed_by_id UUID NOT NULL,
            reference VARCHAR(30) NOT NULL,
            principal_amount NUMERIC(14, 2) NOT NULL,
            currency VARCHAR(3) DEFAULT \'MAD\' NOT NULL,
            annual_interest_rate NUMERIC(5, 2) NOT NULL,
            term_months SMALLINT NOT NULL,
            payment_method VARCHAR(20) DEFAULT \'ANNUITY\' NOT NULL,
            monthly_payment NUMERIC(14, 2) NOT NULL,
            total_interest NUMERIC(14, 2) NOT NULL,
            total_cost NUMERIC(14, 2) NOT NULL,
            outstanding_principal NUMERIC(14, 2) NOT NULL,
            outstanding_interest NUMERIC(14, 2) NOT NULL,
            outstanding_fees NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            status VARCHAR(20) DEFAULT \'ACTIVE\' NOT NULL,
            disbursed_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            next_due_date DATE DEFAULT NULL,
            closed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_loan_reference ON loan (reference)');
        $this->addSql('CREATE UNIQUE INDEX uniq_loan_application ON loan (application_id)');
        $this->addSql('CREATE INDEX idx_loan_customer ON loan (customer_id)');
        $this->addSql('CREATE INDEX idx_loan_status ON loan (status)');
        $this->addSql('CREATE INDEX idx_loan_next_due_date ON loan (next_due_date)');
        $this->addSql('CREATE INDEX idx_loan_disbursed_at ON loan (disbursed_at)');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_loan_application FOREIGN KEY (application_id) REFERENCES loan_application (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_loan_customer FOREIGN KEY (customer_id) REFERENCES customer (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_loan_offer FOREIGN KEY (loan_offer_id) REFERENCES loan_offer (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE loan ADD CONSTRAINT FK_loan_disbursed_by FOREIGN KEY (disbursed_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN loan.disbursed_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN loan.next_due_date IS '(DC2Type:date_immutable)'");
        $this->addSql("COMMENT ON COLUMN loan.closed_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN loan.created_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN loan.updated_at IS '(DC2Type:datetimetz_immutable)'");

        $this->addSql('CREATE TABLE installment (
            id UUID NOT NULL,
            loan_id UUID NOT NULL,
            sequence_number SMALLINT NOT NULL,
            due_date DATE NOT NULL,
            principal_due NUMERIC(14, 2) NOT NULL,
            interest_due NUMERIC(14, 2) NOT NULL,
            fee_due NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            total_due NUMERIC(14, 2) NOT NULL,
            principal_paid NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            interest_paid NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            fee_paid NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            remaining_balance NUMERIC(14, 2) NOT NULL,
            status VARCHAR(20) DEFAULT \'PENDING\' NOT NULL,
            paid_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
            days_overdue SMALLINT DEFAULT 0 NOT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_installment_loan_sequence ON installment (loan_id, sequence_number)');
        $this->addSql('CREATE INDEX idx_installment_loan_status ON installment (loan_id, status)');
        $this->addSql('CREATE INDEX idx_installment_due_status ON installment (due_date, status)');
        $this->addSql('CREATE INDEX idx_installment_status ON installment (status)');
        $this->addSql('ALTER TABLE installment ADD CONSTRAINT FK_installment_loan FOREIGN KEY (loan_id) REFERENCES loan (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN installment.due_date IS '(DC2Type:date_immutable)'");
        $this->addSql("COMMENT ON COLUMN installment.paid_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN installment.created_at IS '(DC2Type:datetimetz_immutable)'");
        $this->addSql("COMMENT ON COLUMN installment.updated_at IS '(DC2Type:datetimetz_immutable)'");

        $this->addSql('CREATE TABLE repayment (
            id UUID NOT NULL,
            loan_id UUID NOT NULL,
            recorded_by_id UUID NOT NULL,
            reference VARCHAR(40) NOT NULL,
            amount NUMERIC(14, 2) NOT NULL,
            principal_allocated NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            interest_allocated NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            fee_allocated NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            unallocated_amount NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            payment_date DATE NOT NULL,
            method VARCHAR(30) NOT NULL,
            note VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_repayment_reference ON repayment (reference)');
        $this->addSql('CREATE INDEX idx_repayment_loan_payment_date ON repayment (loan_id, payment_date)');
        $this->addSql('CREATE INDEX idx_repayment_recorded_by ON repayment (recorded_by_id)');
        $this->addSql('ALTER TABLE repayment ADD CONSTRAINT FK_repayment_loan FOREIGN KEY (loan_id) REFERENCES loan (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE repayment ADD CONSTRAINT FK_repayment_recorded_by FOREIGN KEY (recorded_by_id) REFERENCES app_user (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN repayment.payment_date IS '(DC2Type:date_immutable)'");
        $this->addSql("COMMENT ON COLUMN repayment.created_at IS '(DC2Type:datetimetz_immutable)'");

        $this->addSql('CREATE TABLE repayment_allocation (
            id UUID NOT NULL,
            repayment_id UUID NOT NULL,
            installment_id UUID NOT NULL,
            principal_amount NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            interest_amount NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            fee_amount NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL,
            created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_repayment_allocation ON repayment_allocation (repayment_id, installment_id)');
        $this->addSql('CREATE INDEX idx_repayment_allocation_installment ON repayment_allocation (installment_id)');
        $this->addSql('ALTER TABLE repayment_allocation ADD CONSTRAINT FK_repayment_allocation_repayment FOREIGN KEY (repayment_id) REFERENCES repayment (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE repayment_allocation ADD CONSTRAINT FK_repayment_allocation_installment FOREIGN KEY (installment_id) REFERENCES installment (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql("COMMENT ON COLUMN repayment_allocation.created_at IS '(DC2Type:datetimetz_immutable)'");

        $this->addSql('ALTER TABLE collateral ALTER application_id DROP NOT NULL');
        $this->addSql('ALTER TABLE collateral ADD loan_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_collateral_loan ON collateral (loan_id)');
        $this->addSql('ALTER TABLE collateral ADD CONSTRAINT FK_collateral_loan FOREIGN KEY (loan_id) REFERENCES loan (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE collateral ADD CONSTRAINT chk_collateral_application_or_loan CHECK (application_id IS NOT NULL OR loan_id IS NOT NULL)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE collateral DROP CONSTRAINT chk_collateral_application_or_loan');
        $this->addSql('UPDATE collateral SET application_id = l.application_id FROM loan l WHERE collateral.application_id IS NULL AND collateral.loan_id = l.id');
        $this->addSql('ALTER TABLE collateral DROP CONSTRAINT FK_collateral_loan');
        $this->addSql('DROP INDEX idx_collateral_loan');
        $this->addSql('ALTER TABLE collateral DROP loan_id');
        $this->addSql('ALTER TABLE collateral ALTER application_id SET NOT NULL');
        $this->addSql('DROP TABLE repayment_allocation');
        $this->addSql('DROP TABLE repayment');
        $this->addSql('DROP TABLE installment');
        $this->addSql('DROP TABLE loan');
    }
}
