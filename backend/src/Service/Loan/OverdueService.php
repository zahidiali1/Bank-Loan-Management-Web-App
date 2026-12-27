<?php

declare(strict_types=1);

namespace App\Service\Loan;

use App\Entity\Installment;
use App\Entity\Loan;
use App\Repository\LoanRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Recalculates installment overdue status/days and the loan standing as of a date.
 */
final class OverdueService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoanRepository $loans,
    ) {
    }

    /**
     * @return array{loans: int, installments: int} open loans/installments currently overdue
     */
    public function refresh(?\DateTimeImmutable $asOf = null): array
    {
        $today = ($asOf ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $overdueLoans = 0;
        $overdueInstallments = 0;

        foreach ($this->loans->findOpenWithInstallments() as $loan) {
            foreach ($loan->getInstallments() as $installment) {
                $installment->refreshStatus($today);
                if ($installment->getStatus() === Installment::STATUS_OVERDUE) {
                    ++$overdueInstallments;
                }
            }
            $loan->refreshStanding();
            if ($loan->getStatus() === Loan::STATUS_OVERDUE) {
                ++$overdueLoans;
            }
        }

        $this->em->flush();

        return ['loans' => $overdueLoans, 'installments' => $overdueInstallments];
    }
}
