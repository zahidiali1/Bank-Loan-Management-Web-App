<?php

declare(strict_types=1);

namespace App\Service\Loan;

use App\Entity\LoanOffer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Builds an annuity amortization schedule from the calculator's payment.
 */
final class AmortizationService
{
    public function __construct(private readonly LoanCalculator $calculator)
    {
    }

    /**
     * @return list<array{
     *     sequenceNumber: int,
     *     dueDate: string,
     *     principalDue: string,
     *     interestDue: string,
     *     totalDue: string,
     *     remainingBalance: string
     * }>
     */
    public function schedule(
        LoanOffer $offer,
        string $amount,
        int $termMonths,
        ?\DateTimeImmutable $startDate = null,
    ): array {
        return $this->scheduleForRate($offer->getAnnualInterestRate(), $amount, $termMonths, $startDate);
    }

    /**
     * Builds the schedule from a frozen annual rate (used when disbursing a loan).
     *
     * @return list<array{
     *     sequenceNumber: int,
     *     dueDate: string,
     *     principalDue: string,
     *     interestDue: string,
     *     totalDue: string,
     *     remainingBalance: string
     * }>
     */
    public function scheduleForRate(
        string $annualInterestRate,
        string $amount,
        int $termMonths,
        ?\DateTimeImmutable $startDate = null,
    ): array {
        $principal = BigDecimal::of($amount)->toScale(2, RoundingMode::HalfUp);
        $monthlyRate = $this->calculator->monthlyRateForAnnualRate($annualInterestRate);
        $payment = $this->calculator->payment($principal, $monthlyRate, $termMonths);
        $balance = $principal;
        $start = $startDate ?? new \DateTimeImmutable();
        $rows = [];

        for ($i = 1; $i <= $termMonths; ++$i) {
            $interest = $balance->multipliedBy($monthlyRate)->toScale(2, RoundingMode::HalfUp);
            $principalDue = $i === $termMonths
                ? $balance
                : $payment->minus($interest);
            if (0 > $principalDue->compareTo(BigDecimal::zero())) {
                $principalDue = BigDecimal::zero();
            }
            if ($principalDue->compareTo($balance) > 0) {
                $principalDue = $balance;
            }
            $balance = $balance->minus($principalDue)->toScale(2, RoundingMode::HalfUp);
            if ($balance->isNegative()) {
                $balance = BigDecimal::zero();
            }

            $rows[] = [
                'sequenceNumber' => $i,
                'dueDate' => $start->modify(sprintf('+%d months', $i))->format('Y-m-d'),
                'principalDue' => (string) $principalDue->toScale(2, RoundingMode::HalfUp),
                'interestDue' => (string) $interest,
                'totalDue' => (string) $principalDue->plus($interest)->toScale(2, RoundingMode::HalfUp),
                'remainingBalance' => (string) $balance->toScale(2, RoundingMode::HalfUp),
            ];
        }

        return $rows;
    }
}
