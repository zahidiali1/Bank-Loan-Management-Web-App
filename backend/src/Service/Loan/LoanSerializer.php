<?php

declare(strict_types=1);

namespace App\Service\Loan;

use App\Entity\AppUser;
use App\Entity\Collateral;
use App\Entity\Customer;
use App\Entity\Installment;
use App\Entity\Loan;
use App\Entity\LoanApplication;
use App\Entity\LoanOffer;
use App\Entity\Repayment;
use App\Entity\RepaymentAllocation;

/**
 * Shapes loan, installment, collateral and repayment data for the REST API.
 */
final class LoanSerializer
{
    /**
     * @return array<string, mixed>
     */
    public function summary(Loan $loan): array
    {
        return [
            'id' => (string) $loan->getId(),
            'reference' => $loan->getReference(),
            'status' => $loan->getStatus(),
            'currency' => $loan->getCurrency(),
            'principalAmount' => $this->money($loan->getPrincipalAmount()),
            'annualInterestRate' => $this->money($loan->getAnnualInterestRate()),
            'termMonths' => $loan->getTermMonths(),
            'monthlyPayment' => $this->money($loan->getMonthlyPayment()),
            'totalInterest' => $this->money($loan->getTotalInterest()),
            'totalCost' => $this->money($loan->getTotalCost()),
            'outstandingPrincipal' => $this->money($loan->getOutstandingPrincipal()),
            'outstandingInterest' => $this->money($loan->getOutstandingInterest()),
            'outstandingFees' => $this->money($loan->getOutstandingFees()),
            'disbursedAt' => $loan->getDisbursedAt()->format(DATE_ATOM),
            'nextDueDate' => $loan->getNextDueDate()?->format('Y-m-d'),
            'closedAt' => $loan->getClosedAt()?->format(DATE_ATOM),
            'createdAt' => $loan->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $loan->getUpdatedAt()->format(DATE_ATOM),
            'customer' => $this->customerSummary($loan->getCustomer()),
            'loanOffer' => $this->offerSummary($loan->getLoanOffer()),
            'application' => $this->applicationSummary($loan->getApplication()),
            'disbursedBy' => $this->userSummary($loan->getDisbursedBy()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Loan $loan): array
    {
        $data = $this->summary($loan);
        $data['paymentMethod'] = $loan->getPaymentMethod();
        $data['installments'] = array_values(array_map(
            fn (Installment $installment) => $this->installment($installment),
            $loan->getInstallments()->toArray(),
        ));
        $data['collaterals'] = array_values(array_map(
            fn (Collateral $collateral) => $this->collateral($collateral),
            $loan->getCollaterals()->toArray(),
        ));
        $data['repayments'] = array_values(array_map(
            fn (Repayment $repayment) => $this->repaymentSummary($repayment),
            $loan->getRepayments()->toArray(),
        ));

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function installment(Installment $installment): array
    {
        return [
            'id' => (string) $installment->getId(),
            'sequenceNumber' => $installment->getSequenceNumber(),
            'dueDate' => $installment->getDueDate()->format('Y-m-d'),
            'principalDue' => $this->money($installment->getPrincipalDue()),
            'interestDue' => $this->money($installment->getInterestDue()),
            'feeDue' => $this->money($installment->getFeeDue()),
            'totalDue' => $this->money($installment->getTotalDue()),
            'principalPaid' => $this->money($installment->getPrincipalPaid()),
            'interestPaid' => $this->money($installment->getInterestPaid()),
            'feePaid' => $this->money($installment->getFeePaid()),
            'remainingDue' => $this->money($installment->getRemainingTotal()),
            'remainingBalance' => $this->money($installment->getRemainingBalance()),
            'status' => $installment->getStatus(),
            'paidAt' => $installment->getPaidAt()?->format(DATE_ATOM),
            'daysOverdue' => $installment->getDaysOverdue(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function collateral(Collateral $collateral): array
    {
        return [
            'id' => (string) $collateral->getId(),
            'type' => $collateral->getType(),
            'description' => $collateral->getDescription(),
            'estimatedValue' => $this->money($collateral->getEstimatedValue()),
            'currency' => $collateral->getCurrency(),
            'status' => $collateral->getStatus(),
            'pledgedAt' => $collateral->getPledgedAt()->format('Y-m-d'),
            'releasedAt' => $collateral->getReleasedAt()?->format('Y-m-d'),
            'createdAt' => $collateral->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $collateral->getUpdatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function repaymentSummary(Repayment $repayment): array
    {
        $loan = $repayment->getLoan();
        $customer = $loan?->getCustomer();

        return [
            'id' => (string) $repayment->getId(),
            'reference' => $repayment->getReference(),
            'amount' => $this->money($repayment->getAmount()),
            'principalAllocated' => $this->money($repayment->getPrincipalAllocated()),
            'interestAllocated' => $this->money($repayment->getInterestAllocated()),
            'feeAllocated' => $this->money($repayment->getFeeAllocated()),
            'unallocatedAmount' => $this->money($repayment->getUnallocatedAmount()),
            'paymentDate' => $repayment->getPaymentDate()->format('Y-m-d'),
            'method' => $repayment->getMethod(),
            'note' => $repayment->getNote(),
            'recordedBy' => $this->userSummary($repayment->getRecordedBy()),
            'createdAt' => $repayment->getCreatedAt()->format(DATE_ATOM),
            'loan' => $loan instanceof Loan ? [
                'id' => (string) $loan->getId(),
                'reference' => $loan->getReference(),
                'currency' => $loan->getCurrency(),
                'customer' => $customer instanceof Customer ? [
                    'id' => (string) $customer->getId(),
                    'fullName' => trim($customer->getFirstName().' '.$customer->getLastName()),
                ] : null,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function repaymentDetail(Repayment $repayment): array
    {
        $data = $this->repaymentSummary($repayment);
        $allocations = array_values(array_map(
            fn (RepaymentAllocation $allocation) => $this->allocation($allocation),
            $repayment->getAllocations()->toArray(),
        ));
        usort(
            $allocations,
            static fn (array $a, array $b): int => $a['sequenceNumber'] <=> $b['sequenceNumber'],
        );
        $data['allocations'] = $allocations;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function allocation(RepaymentAllocation $allocation): array
    {
        $installment = $allocation->getInstallment();

        return [
            'id' => (string) $allocation->getId(),
            'installmentId' => $installment instanceof Installment ? (string) $installment->getId() : null,
            'sequenceNumber' => $installment?->getSequenceNumber(),
            'dueDate' => $installment?->getDueDate()->format('Y-m-d'),
            'principalAmount' => $this->money($allocation->getPrincipalAmount()),
            'interestAmount' => $this->money($allocation->getInterestAmount()),
            'feeAmount' => $this->money($allocation->getFeeAmount()),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function customerSummary(?Customer $customer): ?array
    {
        if (!$customer instanceof Customer) {
            return null;
        }

        return [
            'id' => (string) $customer->getId(),
            'firstName' => $customer->getFirstName(),
            'lastName' => $customer->getLastName(),
            'fullName' => trim($customer->getFirstName().' '.$customer->getLastName()),
            'nationalId' => $customer->getNationalId(),
            'email' => $customer->getEmail(),
            'phone' => $customer->getPhone(),
            'country' => $customer->getCountry(),
            'status' => $customer->getStatus(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function offerSummary(?LoanOffer $offer): ?array
    {
        if (!$offer instanceof LoanOffer) {
            return null;
        }

        return [
            'id' => (string) $offer->getId(),
            'name' => $offer->getName(),
            'type' => $offer->getType(),
            'currency' => $offer->getCurrency(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function applicationSummary(?LoanApplication $application): ?array
    {
        if (!$application instanceof LoanApplication) {
            return null;
        }

        return [
            'id' => (string) $application->getId(),
            'reference' => $application->getReference(),
            'status' => $application->getStatus(),
            'purpose' => $application->getPurpose(),
            'requestedAmount' => $this->money($application->getRequestedAmount()),
            'requestedTermMonths' => $application->getRequestedTermMonths(),
            'currency' => $application->getCurrency(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function userSummary(?AppUser $user): ?array
    {
        if (!$user instanceof AppUser) {
            return null;
        }

        return [
            'id' => (string) $user->getId(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'fullName' => trim($user->getFirstName().' '.$user->getLastName()),
            'email' => $user->getEmail(),
            'role' => $user->getRole(),
        ];
    }

    private function money(string $value): string
    {
        return bcadd($value, '0', 2);
    }
}
