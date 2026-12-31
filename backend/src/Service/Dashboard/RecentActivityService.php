<?php

declare(strict_types=1);

namespace App\Service\Dashboard;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\LoanApplication;
use App\Repository\InstallmentRepository;
use App\Repository\LoanApplicationRepository;
use App\Repository\LoanRepository;
use App\Repository\RepaymentRepository;

/**
 * Builds the recent activity feed from the latest workflow events across
 * applications, disbursements, repayments and overdue installments.
 */
final class RecentActivityService
{
    public function __construct(
        private readonly LoanApplicationRepository $applications,
        private readonly LoanRepository $loans,
        private readonly RepaymentRepository $repayments,
        private readonly InstallmentRepository $installments,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit = 8, ?\DateTimeImmutable $asOf = null, int $perType = 5): array
    {
        $today = ($asOf ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $events = [];

        foreach ($this->applications->findRecentlySubmitted($perType) as $application) {
            $at = $application->getSubmittedAt();
            if ($at === null) {
                continue;
            }
            $actor = $application->getSubmittedBy();
            $events[] = $this->event($at, [
                'id' => 'application-submitted-'.$application->getId(),
                'type' => 'APPLICATION_SUBMITTED',
                'reference' => $application->getReference(),
                'customerName' => $this->customerName($application->getCustomer()),
                'actorName' => $this->userName($actor),
                'actorRole' => $actor?->getRole(),
                'amount' => $this->money($application->getRequestedAmount()),
                'currency' => $application->getCurrency(),
                'relatedEntityType' => 'LoanApplication',
                'relatedEntityId' => (string) $application->getId(),
            ]);
        }

        foreach ($this->applications->findRecentlyDecided($perType) as $application) {
            $at = $application->getDecidedAt();
            $actor = $application->getDecidedBy();
            if ($at === null || $actor === null) {
                continue;
            }
            $status = $application->getStatus();
            if ($status === LoanApplication::STATUS_REJECTED) {
                $type = 'APPLICATION_REJECTED';
            } elseif (in_array($status, [LoanApplication::STATUS_APPROVED, LoanApplication::STATUS_DISBURSED], true)) {
                $type = 'APPLICATION_APPROVED';
            } else {
                continue;
            }
            $events[] = $this->event($at, [
                'id' => 'application-decided-'.$application->getId(),
                'type' => $type,
                'reference' => $application->getReference(),
                'customerName' => $this->customerName($application->getCustomer()),
                'actorName' => $this->userName($actor),
                'actorRole' => $actor->getRole(),
                'amount' => $this->money($application->getRequestedAmount()),
                'currency' => $application->getCurrency(),
                'relatedEntityType' => 'LoanApplication',
                'relatedEntityId' => (string) $application->getId(),
            ]);
        }

        foreach ($this->loans->findRecentlyDisbursed($perType) as $loan) {
            $actor = $loan->getDisbursedBy();
            $events[] = $this->event($loan->getDisbursedAt(), [
                'id' => 'loan-disbursed-'.$loan->getId(),
                'type' => 'LOAN_DISBURSED',
                'reference' => $loan->getReference(),
                'customerName' => $this->customerName($loan->getCustomer()),
                'actorName' => $this->userName($actor),
                'actorRole' => $actor?->getRole(),
                'amount' => $this->money($loan->getPrincipalAmount()),
                'currency' => $loan->getCurrency(),
                'relatedEntityType' => 'Loan',
                'relatedEntityId' => (string) $loan->getId(),
            ]);
        }

        foreach ($this->repayments->findRecentlyRecorded($perType) as $repayment) {
            $loan = $repayment->getLoan();
            if ($loan === null) {
                continue;
            }
            $actor = $repayment->getRecordedBy();
            $events[] = $this->event($repayment->getCreatedAt(), [
                'id' => 'repayment-recorded-'.$repayment->getId(),
                'type' => 'REPAYMENT_RECORDED',
                'reference' => $repayment->getReference(),
                'loanReference' => $loan->getReference(),
                'customerName' => $this->customerName($loan->getCustomer()),
                'actorName' => $this->userName($actor),
                'actorRole' => $actor?->getRole(),
                'amount' => $this->money($repayment->getAmount()),
                'currency' => $loan->getCurrency(),
                'relatedEntityType' => 'Loan',
                'relatedEntityId' => (string) $loan->getId(),
            ]);
        }

        foreach ($this->installments->findUnpaidDueBefore($today, $perType) as $installment) {
            $loan = $installment->getLoan();
            if ($loan === null) {
                continue;
            }
            $remaining = $installment->getRemainingTotal();
            if (bccomp($remaining, '0', 2) <= 0) {
                continue;
            }
            $events[] = $this->event($installment->getDueDate(), [
                'id' => 'installment-overdue-'.$installment->getId(),
                'type' => 'INSTALLMENT_OVERDUE',
                'reference' => $loan->getReference(),
                'installmentNumber' => $installment->getSequenceNumber(),
                'dueDate' => $installment->getDueDate()->format('Y-m-d'),
                'customerName' => $this->customerName($loan->getCustomer()),
                'actorName' => null,
                'actorRole' => null,
                'amount' => $this->money($remaining),
                'currency' => $loan->getCurrency(),
                'relatedEntityType' => 'Loan',
                'relatedEntityId' => (string) $loan->getId(),
            ]);
        }

        usort($events, static function (array $a, array $b): int {
            $byTime = $b['at'] <=> $a['at'];

            return $byTime !== 0 ? $byTime : $a['payload']['id'] <=> $b['payload']['id'];
        });

        $result = [];
        foreach (array_slice($events, 0, max(1, $limit)) as $event) {
            $payload = $event['payload'];
            $payload['occurredAt'] = $event['at']->format(DATE_ATOM);
            $result[] = $payload;
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{at: \DateTimeImmutable, payload: array<string, mixed>}
     */
    private function event(\DateTimeImmutable $at, array $payload): array
    {
        return ['at' => $at, 'payload' => $payload];
    }

    private function customerName(?Customer $customer): ?string
    {
        if ($customer === null) {
            return null;
        }
        $name = trim($customer->getFirstName().' '.$customer->getLastName());

        return $name !== '' ? $name : null;
    }

    private function userName(?AppUser $user): ?string
    {
        if ($user === null) {
            return null;
        }
        $name = trim($user->getFirstName().' '.$user->getLastName());

        return $name !== '' ? $name : $user->getEmail();
    }

    private function money(string $amount): string
    {
        return bcadd($amount, '0', 2);
    }
}
