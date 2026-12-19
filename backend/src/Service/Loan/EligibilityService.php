<?php

declare(strict_types=1);

namespace App\Service\Loan;

use App\Entity\Customer;
use App\Entity\LoanOffer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Evaluates a customer against a loan offer's published criteria.
 */
final class EligibilityService
{
    /**
     * @return array{eligible: bool, reasons: list<array{code: string, message: string}>}
     */
    public function evaluate(
        Customer $customer,
        LoanOffer $offer,
        string $amount,
        int $termMonths,
        string $monthlyPayment,
    ): array {
        $reasons = [];
        $add = static function (string $code, string $message) use (&$reasons): void {
            $reasons[] = ['code' => $code, 'message' => $message];
        };

        $principal = BigDecimal::of($amount);
        $payment = BigDecimal::of($monthlyPayment);

        if (!$offer->isActive()) {
            $add('OFFER_INACTIVE', 'This loan offer is not active.');
        }
        if ($customer->getStatus() !== Customer::STATUS_ACTIVE) {
            $add('CUSTOMER_ARCHIVED', 'The customer record is archived.');
        }
        if ($principal->compareTo($offer->getMinAmount()) < 0) {
            $add('AMOUNT_BELOW_MIN', 'Amount is below the minimum for this offer.');
        }
        if ($principal->compareTo($offer->getMaxAmount()) > 0) {
            $add('AMOUNT_ABOVE_MAX', 'Amount is above the maximum for this offer.');
        }
        if ($termMonths < $offer->getMinTermMonths()) {
            $add('TERM_BELOW_MIN', 'Term is below the minimum for this offer.');
        }
        if ($termMonths > $offer->getMaxTermMonths()) {
            $add('TERM_ABOVE_MAX', 'Term is above the maximum for this offer.');
        }

        $income = BigDecimal::of($customer->getMonthlyIncome());
        $minIncome = $offer->getMinMonthlyIncome();
        if ($minIncome !== null && $income->compareTo($minIncome) < 0) {
            $add('MIN_MONTHLY_INCOME', 'Monthly income is below the required minimum.');
        }

        $maxDti = $offer->getMaxDebtToIncomeRatio();
        if ($maxDti !== null) {
            if ($income->isZero() || $income->isNegative()) {
                $add('DEBT_TO_INCOME_RATIO', 'Debt-to-income ratio cannot be evaluated without monthly income.');
            } else {
                $obligations = BigDecimal::of($customer->getMonthlyDebts())->plus($payment);
                $dti = $obligations
                    ->dividedBy($income, 4, RoundingMode::HalfUp)
                    ->multipliedBy('100')
                    ->toScale(2, RoundingMode::HalfUp);
                if ($dti->compareTo($maxDti) > 0) {
                    $add('DEBT_TO_INCOME_RATIO', 'Debt-to-income ratio exceeds the maximum for this offer.');
                }
            }
        }

        $minScore = $offer->getMinCreditScore();
        if ($minScore !== null && ($customer->getCreditScore() === null || $customer->getCreditScore() < $minScore)) {
            $add('MIN_CREDIT_SCORE', 'Credit score is missing or below the required minimum.');
        }

        $minAge = $offer->getMinAge();
        if ($minAge !== null) {
            $dob = $customer->getDateOfBirth();
            if ($dob === null) {
                $add('MIN_AGE', 'Date of birth is missing; minimum age cannot be verified.');
            } elseif ($dob->diff(new \DateTimeImmutable())->y < $minAge) {
                $add('MIN_AGE', 'Customer is below the minimum age for this offer.');
            }
        }

        if ($offer->isEmploymentRequired()
            && !in_array($customer->getEmploymentStatus(), [Customer::EMPLOYED, Customer::SELF_EMPLOYED], true)) {
            $add('EMPLOYMENT_REQUIRED', 'Employment is required for this offer.');
        }

        if ($offer->isCollateralRequired()) {
            $add('COLLATERAL_REQUIRED', 'Collateral verification required (manual check).');
        }

        return ['eligible' => $reasons === [], 'reasons' => $reasons];
    }
}
