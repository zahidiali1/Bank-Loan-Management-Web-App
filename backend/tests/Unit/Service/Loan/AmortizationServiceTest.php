<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Loan;

use App\Entity\LoanOffer;
use App\Service\Loan\AmortizationService;
use App\Service\Loan\LoanCalculator;
use PHPUnit\Framework\TestCase;

final class AmortizationServiceTest extends TestCase
{
    public function testScheduleClearsBalanceAndUsesDueDates(): void
    {
        $offer = new LoanOffer();
        $offer->setAnnualInterestRate('12.00');
        $offer->setProcessingFeeRate('0.00');
        $offer->setProcessingFeeFixed('0.00');

        $rows = (new AmortizationService(new LoanCalculator()))->schedule(
            $offer,
            '1000.00',
            3,
            new \DateTimeImmutable('2026-01-15'),
        );

        self::assertCount(3, $rows);
        self::assertSame(1, $rows[0]['sequenceNumber']);
        self::assertSame('2026-02-15', $rows[0]['dueDate']);
        self::assertSame('2026-04-15', $rows[2]['dueDate']);
        self::assertSame('0.00', $rows[2]['remainingBalance']);
        self::assertGreaterThan(0, (float) $rows[0]['interestDue']);
        self::assertGreaterThan((float) $rows[2]['interestDue'], (float) $rows[0]['interestDue']);
    }

    public function testZeroInterestScheduleSplitsPrincipalEvenly(): void
    {
        $offer = new LoanOffer();
        $offer->setAnnualInterestRate('0.00');

        $rows = (new AmortizationService(new LoanCalculator()))->schedule($offer, '900.00', 3);

        self::assertSame('300.00', $rows[0]['principalDue']);
        self::assertSame('0.00', $rows[0]['interestDue']);
        self::assertSame('300.00', $rows[0]['totalDue']);
        self::assertSame('0.00', $rows[2]['remainingBalance']);
    }
}
