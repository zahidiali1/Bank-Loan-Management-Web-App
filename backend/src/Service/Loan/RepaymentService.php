<?php

declare(strict_types=1);

namespace App\Service\Loan;

use App\Entity\AppUser;
use App\Entity\Installment;
use App\Entity\Loan;
use App\Entity\Repayment;
use App\Entity\RepaymentAllocation;
use App\Repository\RepaymentRepository;
use App\Service\Loan\Exception\WorkflowException;
use App\Service\Notification\NotificationService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Records a repayment, spreads it across the schedule and updates the loan standing.
 */
final class RepaymentService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RepaymentRepository $repayments,
        private readonly RepaymentAllocator $allocator,
        private readonly NotificationService $notifications,
    ) {
    }

    public function record(
        Loan $loan,
        AppUser $actor,
        string $amount,
        \DateTimeImmutable $paymentDate,
        string $method,
        ?string $note = null,
    ): Repayment {
        if ($loan->getStatus() === Loan::STATUS_CLOSED) {
            throw new WorkflowException('Closed loans cannot accept new repayments.');
        }

        $amount = bcadd($amount, '0', 2);
        if (bccomp($amount, '0', 2) <= 0) {
            throw new WorkflowException('Repayment amount must be greater than zero.');
        }
        if (!in_array($method, Repayment::METHODS, true)) {
            throw new WorkflowException('Unsupported repayment method.');
        }

        $note = $note !== null ? trim($note) : null;
        if ($note === '') {
            $note = null;
        }
        if ($note !== null && mb_strlen($note) > 255) {
            throw new WorkflowException('Note must be at most 255 characters.');
        }

        $today = new \DateTimeImmutable('today');

        return $this->em->wrapInTransaction(function () use ($loan, $actor, $amount, $paymentDate, $method, $note, $today): Repayment {
            /** @var list<Installment> $installments */
            $installments = $loan->getInstallments()->toArray();
            usort(
                $installments,
                static fn (Installment $a, Installment $b): int => $a->getSequenceNumber() <=> $b->getSequenceNumber(),
            );

            $open = [];
            $obligations = [];
            foreach ($installments as $installment) {
                if (bccomp($installment->getRemainingTotal(), '0', 2) <= 0) {
                    continue;
                }
                $open[] = $installment;
                $obligations[] = [
                    'fee' => $installment->getRemainingFee(),
                    'interest' => $installment->getRemainingInterest(),
                    'principal' => $installment->getRemainingPrincipal(),
                ];
            }
            if ($open === []) {
                throw new WorkflowException('This loan has no outstanding balance.');
            }

            $result = $this->allocator->allocate($amount, $obligations);

            $repayment = new Repayment();
            $repayment->setReference($this->repayments->nextReference(new \DateTimeImmutable()));
            $repayment->setRecordedBy($actor);
            $repayment->setAmount($amount);
            $repayment->setPaymentDate($paymentDate);
            $repayment->setMethod($method);
            $repayment->setNote($note);
            $repayment->setUnallocatedAmount($result['unallocated']);

            $feeTotal = '0.00';
            $interestTotal = '0.00';
            $principalTotal = '0.00';

            foreach ($open as $index => $installment) {
                $allocation = $result['allocations'][$index];
                $allocated = bcadd(bcadd($allocation['fee'], $allocation['interest'], 2), $allocation['principal'], 2);
                if (bccomp($allocated, '0', 2) <= 0) {
                    continue;
                }

                $row = new RepaymentAllocation();
                $row->setInstallment($installment);
                $row->setFeeAmount($allocation['fee']);
                $row->setInterestAmount($allocation['interest']);
                $row->setPrincipalAmount($allocation['principal']);
                $repayment->addAllocation($row);

                $installment->applyPayment(
                    $allocation['fee'],
                    $allocation['interest'],
                    $allocation['principal'],
                    $today,
                );

                $feeTotal = bcadd($feeTotal, $allocation['fee'], 2);
                $interestTotal = bcadd($interestTotal, $allocation['interest'], 2);
                $principalTotal = bcadd($principalTotal, $allocation['principal'], 2);
            }

            $repayment->setFeeAllocated($feeTotal);
            $repayment->setInterestAllocated($interestTotal);
            $repayment->setPrincipalAllocated($principalTotal);

            $loan->addRepayment($repayment);
            $this->em->persist($repayment);
            $loan->refreshStanding();
            $this->notifications->repaymentRecorded($repayment, $actor);
            $this->em->flush();

            return $repayment;
        });
    }
}
