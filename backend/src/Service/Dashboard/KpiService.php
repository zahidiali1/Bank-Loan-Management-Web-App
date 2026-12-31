<?php

declare(strict_types=1);

namespace App\Service\Dashboard;

use App\Entity\Customer;
use App\Entity\Loan;
use App\Repository\CustomerRepository;
use App\Repository\InstallmentRepository;
use App\Repository\LoanRepository;

/**
 * Computes the live portfolio KPI figures shown on the dashboard.
 */
final class KpiService
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly LoanRepository $loans,
        private readonly InstallmentRepository $installments,
        private readonly ReportingCurrencyConverter $converter,
    ) {
    }

    /**
     * @return array{
     *     totalCustomers: int,
     *     activeCustomers: int,
     *     activeLoans: int,
     *     overdueLoans: int,
     *     outstandingBalance: string,
     *     overdueAmount: string
     * }
     */
    public function getKpis(?\DateTimeImmutable $asOf = null): array
    {
        $today = ($asOf ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $rates = $this->converter->rates();

        $outstanding = '0.00';
        foreach ($this->loans->findOpenBalances() as $row) {
            $total = bcadd(bcadd($row['principal'], $row['interest'], 2), $row['fees'], 2);
            $outstanding = bcadd(
                $outstanding,
                $this->converter->toReporting($total, $row['currency'], $rates),
                2,
            );
        }

        $overdue = '0.00';
        $overdueLoanIds = [];
        foreach ($this->installments->findUnpaidDueBefore($today) as $installment) {
            $loan = $installment->getLoan();
            if (!$loan instanceof Loan) {
                continue;
            }
            $remaining = $installment->getRemainingTotal();
            if (bccomp($remaining, '0', 2) <= 0) {
                continue;
            }
            $overdue = bcadd(
                $overdue,
                $this->converter->toReporting($remaining, $loan->getCurrency(), $rates),
                2,
            );
            $overdueLoanIds[(string) $loan->getId()] = true;
        }

        return [
            'totalCustomers' => $this->customers->count([]),
            'activeCustomers' => $this->customers->count(['status' => Customer::STATUS_ACTIVE]),
            'activeLoans' => $this->loans->countOpen(),
            'overdueLoans' => count($overdueLoanIds),
            'outstandingBalance' => $outstanding,
            'overdueAmount' => $overdue,
        ];
    }
}
