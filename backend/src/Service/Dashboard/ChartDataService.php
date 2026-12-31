<?php

declare(strict_types=1);

namespace App\Service\Dashboard;

use App\Entity\Loan;
use App\Entity\LoanOffer;
use App\Repository\InstallmentRepository;
use App\Repository\LoanRepository;
use App\Repository\RepaymentRepository;

/**
 * Builds the dashboard chart series for a given calendar year.
 */
final class ChartDataService
{
    public function __construct(
        private readonly LoanRepository $loans,
        private readonly RepaymentRepository $repayments,
        private readonly InstallmentRepository $installments,
        private readonly ReportingCurrencyConverter $converter,
    ) {
    }

    /**
     * @return array{
     *     year: int,
     *     monthlyDisbursements: list<string>,
     *     repayments: list<string>,
     *     overdue: list<string>,
     *     loanMix: list<array{type: string, count: int}>
     * }
     */
    public function getCharts(?int $year = null, ?\DateTimeImmutable $asOf = null): array
    {
        $today = ($asOf ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $year ??= (int) $today->format('Y');
        $start = new \DateTimeImmutable(sprintf('%04d-01-01', $year));
        $end = new \DateTimeImmutable(sprintf('%04d-01-01', $year + 1));
        $rates = $this->converter->rates();

        $monthlyDisbursements = array_fill(0, 12, '0.00');
        foreach ($this->loans->findDisbursedBetween($start, $end) as $row) {
            $month = (int) $row['disbursedAt']->format('n') - 1;
            $monthlyDisbursements[$month] = bcadd(
                $monthlyDisbursements[$month],
                $this->converter->toReporting($row['principalAmount'], $row['currency'], $rates),
                2,
            );
        }

        $repayments = array_fill(0, 12, '0.00');
        foreach ($this->repayments->findPaidBetween($start, $end) as $row) {
            $month = (int) $row['paymentDate']->format('n') - 1;
            $repayments[$month] = bcadd(
                $repayments[$month],
                $this->converter->toReporting($row['amount'], $row['currency'], $rates),
                2,
            );
        }

        $overdue = array_fill(0, 12, '0.00');
        $overdueEnd = $end < $today ? $end : $today;
        if ($start < $overdueEnd) {
            foreach ($this->installments->findUnpaidDueBetween($start, $overdueEnd) as $installment) {
                $loan = $installment->getLoan();
                if (!$loan instanceof Loan) {
                    continue;
                }
                $month = (int) $installment->getDueDate()->format('n') - 1;
                $overdue[$month] = bcadd(
                    $overdue[$month],
                    $this->converter->toReporting($installment->getRemainingTotal(), $loan->getCurrency(), $rates),
                    2,
                );
            }
        }

        $mixCounts = array_fill_keys(LoanOffer::TYPES, 0);
        foreach ($this->loans->countOpenByOfferType() as $row) {
            $type = (string) $row['type'];
            if (array_key_exists($type, $mixCounts)) {
                $mixCounts[$type] = (int) $row['total'];
            }
        }
        $loanMix = [];
        foreach (LoanOffer::TYPES as $type) {
            $loanMix[] = ['type' => $type, 'count' => $mixCounts[$type]];
        }

        return [
            'year' => $year,
            'monthlyDisbursements' => $monthlyDisbursements,
            'repayments' => $repayments,
            'overdue' => $overdue,
            'loanMix' => $loanMix,
        ];
    }
}
