<?php

declare(strict_types=1);

namespace App\Service\Loan;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\Installment;
use App\Entity\Loan;
use App\Entity\LoanApplication;
use App\Entity\LoanOffer;
use App\Repository\LoanRepository;
use App\Service\Loan\Exception\WorkflowException;
use App\Service\Notification\NotificationService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Creates the loan and its amortization schedule from an approved application.
 */
final class LoanDisbursementService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoanRepository $loans,
        private readonly LoanCalculator $calculator,
        private readonly AmortizationService $amortization,
        private readonly NotificationService $notifications,
    ) {
    }

    public function disburse(
        LoanApplication $application,
        AppUser $actor,
        ?\DateTimeImmutable $disbursedAt = null,
    ): Loan {
        if ($application->getStatus() !== LoanApplication::STATUS_APPROVED) {
            throw new WorkflowException('Only approved applications can be disbursed.');
        }
        if ($this->loans->findOneBy(['application' => $application]) instanceof Loan) {
            throw new WorkflowException('This application has already been disbursed.');
        }

        $customer = $application->getCustomer();
        $offer = $application->getLoanOffer();
        if (!$customer instanceof Customer || !$offer instanceof LoanOffer) {
            throw new WorkflowException('The application is incomplete and cannot be disbursed.');
        }
        if ($customer->getStatus() !== Customer::STATUS_ACTIVE) {
            throw new WorkflowException('The customer record must be active to disburse the loan.');
        }

        $date = $disbursedAt ?? new \DateTimeImmutable();
        $amount = bcadd($application->getRequestedAmount(), '0', 2);
        $term = $application->getRequestedTermMonths();

        $calculation = $this->calculator->calculate($offer, $amount, $term);
        $schedule = $this->amortization->scheduleForRate(
            $offer->getAnnualInterestRate(),
            $amount,
            $term,
            $date,
        );
        if ($schedule === []) {
            throw new WorkflowException('Unable to build an amortization schedule.');
        }

        return $this->em->wrapInTransaction(function () use ($application, $actor, $customer, $offer, $date, $calculation, $schedule): Loan {
            $loan = new Loan();
            $loan->setReference($this->loans->nextReference($date));
            $loan->setApplication($application);
            $loan->setCustomer($customer);
            $loan->setLoanOffer($offer);
            $loan->setDisbursedBy($actor);
            $loan->setPrincipalAmount($calculation['principal']);
            $loan->setCurrency($application->getCurrency());
            $loan->setAnnualInterestRate($offer->getAnnualInterestRate());
            $loan->setTermMonths($application->getRequestedTermMonths());
            $loan->setPaymentMethod(Loan::PAYMENT_ANNUITY);
            $loan->setMonthlyPayment($calculation['monthlyPayment']);
            $loan->setTotalInterest($calculation['totalInterest']);
            $loan->setTotalCost($calculation['totalCost']);
            $loan->setOutstandingPrincipal($calculation['principal']);
            $loan->setOutstandingInterest($calculation['totalInterest']);
            $loan->setOutstandingFees('0.00');
            $loan->setStatus(Loan::STATUS_ACTIVE);
            $loan->setDisbursedAt($date);
            $loan->setNextDueDate(new \DateTimeImmutable($schedule[0]['dueDate']));

            foreach ($schedule as $row) {
                $installment = new Installment();
                $installment->setSequenceNumber($row['sequenceNumber']);
                $installment->setDueDate(new \DateTimeImmutable($row['dueDate']));
                $installment->setPrincipalDue($row['principalDue']);
                $installment->setInterestDue($row['interestDue']);
                $installment->setTotalDue($row['totalDue']);
                $installment->setRemainingBalance($row['remainingBalance']);
                $installment->setStatus(Installment::STATUS_PENDING);
                $loan->addInstallment($installment);
                $this->em->persist($installment);
            }

            foreach ($application->getCollaterals() as $collateral) {
                $loan->addCollateral($collateral);
            }

            // Align outstanding balances and next due date with the generated schedule.
            $loan->refreshStanding();

            $application->setStatus(LoanApplication::STATUS_DISBURSED);
            $this->notifications->loanDisbursed($loan, $actor);
            $this->em->persist($loan);
            $this->em->flush();

            return $loan;
        });
    }
}
