<?php

declare(strict_types=1);

namespace App\Service\Notification;

use App\Entity\AppUser;
use App\Entity\Loan;
use App\Entity\LoanApplication;
use App\Entity\Notification;
use App\Entity\Repayment;
use App\Message\SendNotificationEmailMessage;
use App\Repository\AppUserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Creates in-app notifications and queues email delivery according to each recipient's preference.
 *
 * Callers are responsible for flushing the entity manager (several call sites run inside
 * their own transaction), so notifications are persisted here but not flushed.
 */
final class NotificationService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AppUserRepository $users,
        private readonly MessageBusInterface $bus,
    ) {
    }

    public function notify(
        AppUser $recipient,
        string $type,
        string $title,
        string $message,
        ?string $relatedEntityType = null,
        ?Uuid $relatedEntityId = null,
    ): Notification {
        $notification = new Notification();
        $notification->setRecipient($recipient);
        $notification->setType($type);
        $notification->setTitle($title);
        $notification->setMessage($message);
        $notification->setRelatedEntityType($relatedEntityType);
        $notification->setRelatedEntityId($relatedEntityId);
        $notification->setChannel($recipient->getNotificationChannel());

        $this->em->persist($notification);

        if (in_array($notification->getChannel(), [Notification::CHANNEL_EMAIL, Notification::CHANNEL_BOTH], true)) {
            $this->bus->dispatch(new SendNotificationEmailMessage((string) $notification->getId()));
        }

        return $notification;
    }

    /**
     * @param iterable<AppUser|null> $recipients
     * @return int number of notifications created
     */
    public function notifyMany(
        iterable $recipients,
        string $type,
        string $title,
        string $message,
        ?string $relatedEntityType = null,
        ?Uuid $relatedEntityId = null,
        ?AppUser $exclude = null,
    ): int {
        $count = 0;
        $seen = [];
        $excludeId = $exclude !== null ? (string) $exclude->getId() : null;

        foreach ($recipients as $recipient) {
            if (!$recipient instanceof AppUser || !$recipient->isActive()) {
                continue;
            }
            $id = (string) $recipient->getId();
            if ($id === $excludeId || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $this->notify($recipient, $type, $title, $message, $relatedEntityType, $relatedEntityId);
            ++$count;
        }

        return $count;
    }

    public function applicationSubmitted(LoanApplication $application): int
    {
        $recipients = $this->users->findActiveByRoles([
            AppUser::ROLE_CREDIT_ANALYST,
            AppUser::ROLE_LENDING_MANAGER,
            AppUser::ROLE_ADMIN,
        ], $application->getSubmittedBy());

        return $this->notifyMany(
            $recipients,
            Notification::TYPE_APPLICATION_SUBMITTED,
            'New loan application submitted',
            sprintf(
                '%s submitted application %s for %s (%s).',
                $this->actorName($application->getSubmittedBy(), 'A loan officer'),
                $application->getReference(),
                $this->customerName($application),
                $this->money($application->getRequestedAmount(), $application->getCurrency()),
            ),
            'LoanApplication',
            $application->getId(),
        );
    }

    public function applicationUnderReview(LoanApplication $application, AppUser $actor): int
    {
        return $this->notifyMany(
            [$application->getSubmittedBy()],
            Notification::TYPE_APPLICATION_UNDER_REVIEW,
            'Application under review',
            sprintf(
                '%s started reviewing application %s for %s.',
                $this->actorName($actor, 'A credit analyst'),
                $application->getReference(),
                $this->customerName($application),
            ),
            'LoanApplication',
            $application->getId(),
            $actor,
        );
    }

    public function applicationApproved(LoanApplication $application, AppUser $actor): int
    {
        return $this->notifyMany(
            [$application->getSubmittedBy()],
            Notification::TYPE_APPLICATION_APPROVED,
            'Application approved',
            sprintf(
                '%s approved application %s for %s (%s).',
                $this->actorName($actor, 'A lending manager'),
                $application->getReference(),
                $this->customerName($application),
                $this->money($application->getRequestedAmount(), $application->getCurrency()),
            ),
            'LoanApplication',
            $application->getId(),
            $actor,
        );
    }

    public function applicationRejected(LoanApplication $application, AppUser $actor): int
    {
        $reason = trim((string) $application->getDecisionComment());
        $message = sprintf(
            '%s rejected application %s for %s.',
            $this->actorName($actor, 'A lending manager'),
            $application->getReference(),
            $this->customerName($application),
        );
        if ($reason !== '') {
            $message .= ' Reason: '.$reason;
        }

        return $this->notifyMany(
            [$application->getSubmittedBy()],
            Notification::TYPE_APPLICATION_REJECTED,
            'Application rejected',
            $message,
            'LoanApplication',
            $application->getId(),
            $actor,
        );
    }

    public function loanDisbursed(Loan $loan, AppUser $actor): int
    {
        $application = $loan->getApplication();

        return $this->notifyMany(
            [$application?->getSubmittedBy()],
            Notification::TYPE_LOAN_DISBURSED,
            'Loan disbursed',
            sprintf(
                '%s disbursed loan %s for %s (%s).',
                $this->actorName($actor, 'A lending manager'),
                $loan->getReference(),
                $this->loanCustomerName($loan),
                $this->money($loan->getPrincipalAmount(), $loan->getCurrency()),
            ),
            'Loan',
            $loan->getId(),
            $actor,
        );
    }

    public function repaymentRecorded(Repayment $repayment, AppUser $actor): int
    {
        $loan = $repayment->getLoan();
        if (!$loan instanceof Loan) {
            return 0;
        }

        return $this->notifyMany(
            [$loan->getApplication()?->getSubmittedBy(), $loan->getDisbursedBy()],
            Notification::TYPE_REPAYMENT_RECORDED,
            'Repayment received',
            sprintf(
                '%s recorded repayment %s of %s for loan %s.',
                $this->actorName($actor, 'A loan officer'),
                $repayment->getReference(),
                $this->money($repayment->getAmount(), $loan->getCurrency()),
                $loan->getReference(),
            ),
            'Loan',
            $loan->getId(),
            $actor,
        );
    }

    private function actorName(?AppUser $user, string $fallback): string
    {
        if ($user === null) {
            return $fallback;
        }
        $name = $user->getFullName();

        return $name !== '' ? $name : $user->getEmail();
    }

    private function customerName(LoanApplication $application): string
    {
        $customer = $application->getCustomer();
        if ($customer === null) {
            return 'Customer';
        }
        $name = trim($customer->getFirstName().' '.$customer->getLastName());

        return $name !== '' ? $name : 'Customer';
    }

    private function loanCustomerName(Loan $loan): string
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
