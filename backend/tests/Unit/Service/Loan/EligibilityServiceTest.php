<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Loan;

use App\Entity\Customer;
use App\Entity\LoanOffer;
use App\Service\Loan\EligibilityService;
use PHPUnit\Framework\TestCase;

final class EligibilityServiceTest extends TestCase
{
    public function testEligibleCustomerPassesAllRules(): void
    {
        $result = (new EligibilityService())->evaluate(
            $this->customer(),
            $this->offer(),
            '20000.00',
            24,
            '900.00',
        );

        self::assertTrue($result['eligible']);
        self::assertSame([], $result['reasons']);
    }

    public function testEachFailedRuleProducesAReason(): void
    {
        $customer = $this->customer();
        $customer->setMonthlyIncome('1000.00');
        $customer->setCreditScore(500);
        $customer->setEmploymentStatus(Customer::UNEMPLOYED);
        $customer->setDateOfBirth(new \DateTimeImmutable('2015-01-01'));
        $customer->archive();

        $offer = $this->offer();
        $offer->setIsActive(false);
        $offer->setCollateralRequired(true);

        $result = (new EligibilityService())->evaluate($customer, $offer, '1000.00', 3, '500.00');
        $codes = array_column($result['reasons'], 'code');

        self::assertFalse($result['eligible']);
        foreach ([
            'OFFER_INACTIVE',
            'CUSTOMER_ARCHIVED',
            'AMOUNT_BELOW_MIN',
            'TERM_BELOW_MIN',
            'MIN_MONTHLY_INCOME',
            'DEBT_TO_INCOME_RATIO',
            'MIN_CREDIT_SCORE',
            'MIN_AGE',
            'EMPLOYMENT_REQUIRED',
            'COLLATERAL_REQUIRED',
        ] as $code) {
            self::assertContains($code, $codes);
        }
    }

    public function testDebtToIncomeUsesPaymentAndExistingDebts(): void
    {
        $customer = $this->customer();
        $customer->setMonthlyDebts('3000.00');
        $offer = $this->offer();
        $offer->setMaxDebtToIncomeRatio('35.00');

        $result = (new EligibilityService())->evaluate($customer, $offer, '20000.00', 24, '1000.00');
        $codes = array_column($result['reasons'], 'code');

        self::assertFalse($result['eligible']);
        self::assertContains('DEBT_TO_INCOME_RATIO', $codes);
    }

    private function customer(): Customer
    {
        $customer = new Customer();
        $customer->setMonthlyIncome('5000.00');
        $customer->setMonthlyDebts('500.00');
        $customer->setCreditScore(720);
        $customer->setEmploymentStatus(Customer::EMPLOYED);
        $customer->setDateOfBirth(new \DateTimeImmutable('1992-05-14'));

        return $customer;
    }

    private function offer(): LoanOffer
    {
        $offer = new LoanOffer();
        $offer->setMinAmount('5000.00');
        $offer->setMaxAmount('50000.00');
        $offer->setMinTermMonths(6);
        $offer->setMaxTermMonths(60);
        $offer->setMinMonthlyIncome('4000.00');
        $offer->setMaxDebtToIncomeRatio('40.00');
        $offer->setMinCreditScore(600);
        $offer->setMinAge(21);
        $offer->setEmploymentRequired(true);
        $offer->setIsActive(true);

        return $offer;
    }
}
