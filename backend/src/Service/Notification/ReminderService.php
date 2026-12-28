<?php

declare(strict_types=1);

namespace App\Service\Notification;

use App\Entity\AppUser;
use App\Entity\Installment;
use App\Entity\Loan;
use App\Entity\Notification;
use App\Repository\LoanRepository;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Produces payment-due reminders and overdue alerts for responsible staff.
 */
final class ReminderService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoanRepository $loans,
        private readonly NotificationRepository $notifications,
        private readonly NotificationService $notificationService,
    ) {
    }

    /**
     * Notifies responsible users about unpaid installments due within the next `$days` days.
     *
     * @return array{installments: int, notifications: int}
     */
    public function sendPaymentDueReminders(?\DateTimeImmutable $asOf = null, int $days = 3): array
    {
        $today = ($asOf ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $days = max(0, min(60, $days));
        $until = $today->modify('+'.$days.' days');

        $installments = 0;
        $created = 0;

        foreach ($this->loans->findOpenWithInstallments() as $loan) {
            foreach ($loan->getInstallments() as $installment) {
                if ($installment->getStatus() === Installment::STATUS_PAID
                    || bccomp($installment->getRemainingTotal(), '0', 2) <= 0) {
                    continue;
                }
                $due = $installment->getDueDate()->setTime(0, 0);
                if ($due < $today || $due > $until) {
                    continue;
                }
                if ($this->notifications->existsForTypeAndEntity(
                    Notification::TYPE_PAYMENT_DUE,
                    'Installment',
                    $installment->getId(),
                )) {
                    continue;
                }

                $count = $this->notificationService->notifyMany(
                    $this->loanRecipients($loan),
                    Notification::TYPE_PAYMENT_DUE,
                    'Payment due soon',
                    sprintf(
                        'Installment #%d of loan %s for %s (%s) is due on %s.',
                        $installment->getSequenceNumber(),
                        $loan->getReference(),
                        $this->customerName($loan),
                        $this->money($installment->getRemainingTotal(), $loan->getCurrency()),
                        $due->format('Y-m-d'),
                    ),
                    'Installment',
                    $installment->getId(),
                );
                if ($count > 0) {
                    ++$installments;
                    $created += $count;
                }
            }
        }

        $this->em->flush();

        return ['installments' => $installments, 'notifications' => $created];
    }

    /**
     * Notifies responsible users about overdue installments that have not been announced yet.
     *
     * @return array{installments: int, notifications: int}
     */
    public function notifyOverdue(?\DateTimeImmutable $asOf = null): array
    {
        $today = ($asOf ?? new \DateTimeImmutable('today'))->setTime(0, 0);

        $installments = 0;
        $created = 0;

        foreach ($this->loans->findOpenWithInstallments() as $loan) {
            foreach ($loan->getInstallments() as $installment) {
                if ($installment->getStatus() !== Installment::STATUS_OVERDUE
                    || bccomp($installment->getRemainingTotal(), '0', 2) <= 0) {
                    continue;
                }
                if ($this->notifications->existsForTypeAndEntity(
                    Notification::TYPE_INSTALLMENT_OVERDUE,
                    'Installment',
                    $installment->getId(),
                )) {
                    continue;
                }

                $daysOverdue = max(0, $installment->getDaysOverdue());
                if ($daysOverdue === 0 && $installment->getDueDate() < $today) {
                    $daysOverdue = (int) $installment->getDueDate()->diff($today)->days;
                }

                $count = $this->notificationService->notifyMany(
                    $this->loanRecipients($loan),
                    Notification::TYPE_INSTALLMENT_OVERDUE,
                    'Installment overdue',
                    sprintf(
                        'Installment #%d of loan %s for %s (%s) is overdue since %s (%d day(s) overdue).',
                        $installment->getSequenceNumber(),
                        $loan->getReference(),
                        $this->customerName($loan),
                        $this->money($installment->getRemainingTotal(), $loan->getCurrency()),
                        $installment->getDueDate()->format('Y-m-d'),
                        $daysOverdue,
                    ),
                    'Installment',
                    $installment->getId(),
                );
                if ($count > 0) {
                    ++$installments;
                    $created += $count;
                }
            }
        }

        $this->em->flush();

        return ['installments' => $installments, 'notifications' => $created];
    }

    /**
     * @return list<AppUser>
     */
    private function loanRecipients(Loan $loan): array
    {
        return array_values(array_filter([
            $loan->getApplication()?->getSubmittedBy(),
            $loan->getDisbursedBy(),
        ], static fn (?AppUser $user): bool => $user instanceof AppUser));
    }

    private function customerName(Loan $loan): string
    {
        $customer = $loan->getCustomer();
        if ($customer === null) {
            return 'Customer';
        }
        $name = trim($customer->getFirstName().' '.$customer->getLastName());

        return $name !== '' ? $name : 'Customer';
    }

    private function money(string $amount, string $currency): string
    {
        return number_format((float) $amount, 2, '.', ',').' '.$currency;
    }
}
