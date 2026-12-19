<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Loan;

use App\Entity\LoanOffer;
use App\Service\Loan\LoanCalculator;
use PHPUnit\Framework\TestCase;

final class LoanCalculatorTest extends TestCase
{
    public function testAnnuityPaymentAndTotals(): void
    {
        $offer = $this->offer('7.50', '1.00', '0.00');
        $result = (new LoanCalculator())->calculate($offer, '12000.00', 12);

        // r = 0.00625, n = 12, P = 12000 -> 1041.09 (rounded half-up), interest and fee included in cost.
        self::assertSame('1041.09', $result['monthlyPayment']);
        self::assertSame('120.00', $result['processingFee']);
        self::assertSame('493.08', $result['totalInterest']);
        self::assertSame('12613.08', $result['totalCost']);
        self::assertSame(12, $result['termMonths']);
    }

    public function testZeroInterestUsesStraightDivision(): void
    {
        $result = (new LoanCalculator())->calculate($this->offer('0.00', '0.00', '25.00'), '3000.00', 3);

        self::assertSame('1000.00', $result['monthlyPayment']);
        self::assertSame('25.00', $result['processingFee']);
        self::assertSame('0.00', $result['totalInterest']);
        self::assertSame('3025.00', $result['totalCost']);
    }

    private function offer(string $rate, string $feeRate, string $feeFixed): LoanOffer
    {
        $offer = new LoanOffer();
        $offer->setAnnualInterestRate($rate);
        $offer->setProcessingFeeRate($feeRate);
        $offer->setProcessingFeeFixed($feeFixed);

        return $offer;
    }
}
