<?php

declare(strict_types=1);

namespace App\Service\Loan;

use App\Entity\LoanOffer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Pure annuity loan calculations. No persistence, no side effects.
 */
final class LoanCalculator
{
    private const SCALE = 20;

    /**
     * @return array{
     *     principal: string,
     *     termMonths: int,
     *     monthlyPayment: string,
     *     processingFee: string,
     *     totalInterest: string,
     *     totalCost: string
     * }
     */
    public function calculate(LoanOffer $offer, string $amount, int $termMonths): array
    {
        $principal = BigDecimal::of($amount)->toScale(2, RoundingMode::HalfUp);
        $monthlyRate = $this->monthlyRate($offer);
        $payment = $this->payment($principal, $monthlyRate, $termMonths);

        $fee = $principal
            ->multipliedBy(BigDecimal::of($offer->getProcessingFeeRate())->dividedBy('100', self::SCALE, RoundingMode::HalfUp))
            ->plus($offer->getProcessingFeeFixed())
            ->toScale(2, RoundingMode::HalfUp);

        $interest = $payment->multipliedBy($termMonths)->minus($principal)->toScale(2, RoundingMode::HalfUp);
        $cost = $principal->plus($interest)->plus($fee)->toScale(2, RoundingMode::HalfUp);

        return [
            'principal' => (string) $principal,
            'termMonths' => $termMonths,
            'monthlyPayment' => (string) $payment,
            'processingFee' => (string) $fee,
            'totalInterest' => (string) $interest,
            'totalCost' => (string) $cost,
        ];
    }

    public function monthlyRate(LoanOffer $offer): BigDecimal
    {
        return $this->monthlyRateForAnnualRate($offer->getAnnualInterestRate());
    }

    public function monthlyRateForAnnualRate(string $annualInterestRate): BigDecimal
    {
        return BigDecimal::of($annualInterestRate)
            ->dividedBy('100', self::SCALE, RoundingMode::HalfUp)
            ->dividedBy('12', self::SCALE, RoundingMode::HalfUp);
    }

    public function payment(BigDecimal $principal, BigDecimal $monthlyRate, int $termMonths): BigDecimal
    {
        if ($monthlyRate->isZero()) {
            return $principal->dividedBy($termMonths, 2, RoundingMode::HalfUp);
        }

        $growth = $monthlyRate->plus(1)->power($termMonths);
        $discount = BigDecimal::one()->dividedBy($growth, self::SCALE, RoundingMode::HalfUp);

        return $principal
            ->multipliedBy($monthlyRate)
            ->dividedBy(BigDecimal::one()->minus($discount), self::SCALE, RoundingMode::HalfUp)
            ->toScale(2, RoundingMode::HalfUp);
    }
}
