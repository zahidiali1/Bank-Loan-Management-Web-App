<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Installment;
use App\Entity\Loan;
use PHPUnit\Framework\TestCase;

final class LoanStandingTest extends TestCase
{
    public function testInstallmentBecomesOverdueWithDaysCountAndPartialWhenPaid(): void
    {
        $installment = $this->installment(1, '2026-01-10', '100.00', '10.00');

        $installment->refreshStatus(new \DateTimeImmutable('2026-01-10'));
        self::assertSame(Installment::STATUS_PENDING, $installment->getStatus());
        self::assertSame(0, $installment->getDaysOverdue());

        $installment->refreshStatus(new \DateTimeImmutable('2026-01-25'));
        self::assertSame(Installment::STATUS_OVERDUE, $installment->getStatus());
        self::assertSame(15, $installment->getDaysOverdue());

        $installment->applyPayment('0.00', '0.00', '40.00', new \DateTimeImmutable('2026-01-25'));
        self::assertSame(Installment::STATUS_OVERDUE, $installment->getStatus());
        self::assertSame('40.00', $installment->getPrincipalPaid());
        self::assertSame('70.00', $installment->getRemainingTotal());
        self::assertNull($installment->getPaidAt());
        self::assertSame(15, $installment->getDaysOverdue());

        $installment->applyPayment('0.00', '10.00', '60.00', new \DateTimeImmutable('2026-01-26'));
        self::assertSame(Installment::STATUS_PAID, $installment->getStatus());
        self::assertSame(0, $installment->getDaysOverdue());
        self::assertSame('0.00', $installment->getRemainingTotal());
        self::assertNotNull($installment->getPaidAt());
    }

    public function testInstallmentPaidBeforeDueDateIsPendingWhenNothingPaid(): void
    {
        $installment = $this->installment(1, '2026-02-10', '100.00', '10.00');

        $installment->applyPayment('0.00', '0.00', '25.00', new \DateTimeImmutable('2026-01-20'));
        self::assertSame(Installment::STATUS_PARTIAL, $installment->getStatus());
        self::assertSame(0, $installment->getDaysOverdue());
        self::assertNull($installment->getPaidAt());
    }

    public function testLoanStandingBecomesOverdueThenClosed(): void
    {
        $loan = new Loan();
        $first = $this->installment(1, '2026-01-10', '100.00', '10.00');
        $second = $this->installment(2, '2026-02-10', '100.00', '5.00');
        $loan->addInstallment($first);
        $loan->addInstallment($second);

        $first->refreshStatus(new \DateTimeImmutable('2026-01-15'));
        $second->refreshStatus(new \DateTimeImmutable('2026-01-15'));
        $loan->refreshStanding();
        self::assertSame(Loan::STATUS_OVERDUE, $loan->getStatus());
        self::assertSame('2026-01-10', $loan->getNextDueDate()?->format('Y-m-d'));
        self::assertSame('200.00', $loan->getOutstandingPrincipal());
        self::assertSame('15.00', $loan->getOutstandingInterest());
        self::assertNull($loan->getClosedAt());

        $first->applyPayment('0.00', '10.00', '100.00', new \DateTimeImmutable('2026-01-16'));
        $loan->refreshStanding();
        self::assertSame(Loan::STATUS_ACTIVE, $loan->getStatus());
        self::assertSame('2026-02-10', $loan->getNextDueDate()?->format('Y-m-d'));
        self::assertSame('100.00', $loan->getOutstandingPrincipal());
        self::assertSame('5.00', $loan->getOutstandingInterest());
        self::assertNull($loan->getClosedAt());

        $second->applyPayment('0.00', '5.00', '100.00', new \DateTimeImmutable('2026-02-01'));
        $loan->refreshStanding();
        self::assertSame(Loan::STATUS_CLOSED, $loan->getStatus());
        self::assertSame('0.00', $loan->getOutstandingPrincipal());
        self::assertSame('0.00', $loan->getOutstandingInterest());
        self::assertNull($loan->getNextDueDate());
        self::assertNotNull($loan->getClosedAt());
    }

    private function installment(int $sequence, string $dueDate, string $principal, string $interest): Installment
    {
        $installment = new Installment();
        $installment->setSequenceNumber($sequence);
        $installment->setDueDate(new \DateTimeImmutable($dueDate));
        $installment->setPrincipalDue($principal);
        $installment->setInterestDue($interest);
        $installment->setFeeDue('0.00');
        $installment->setTotalDue(bcadd($principal, $interest, 2));
        $installment->setRemainingBalance('0.00');

        return $installment;
    }
}
