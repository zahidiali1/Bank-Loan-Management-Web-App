<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\AppUser;
use App\Entity\Notification;
use App\Message\SendNotificationEmailMessage;
use App\Repository\NotificationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;
use Twig\Environment;

#[AsMessageHandler]
final class SendNotificationEmailHandler
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
        #[Autowire('%env(MAILER_FROM_ADDRESS)%')]
        private readonly string $fromAddress,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendUrl,
    ) {
    }

    public function __invoke(SendNotificationEmailMessage $message): void
    {
        $notification = $this->notifications->find($message->notificationId);
        if (!$notification instanceof Notification || $notification->getEmailSentAt() !== null) {
            return;
        }
        $recipient = $notification->getRecipient();
        if (!$recipient instanceof AppUser || !$recipient->isActive()) {
            return;
        }

        [$actionUrl, $actionLabel] = $this->actionLink($notification);
        $html = $this->twig->render('email/notification.html.twig', [
            'notification' => $notification,
            'recipient' => $recipient,
            'actionUrl' => $actionUrl,
            'actionLabel' => $actionLabel,
            'settingsUrl' => rtrim($this->frontendUrl, '/').'/settings',
        ]);

        $email = (new Email())
            ->from($this->fromAddress)
            ->to($recipient->getEmail())
            ->subject($notification->getTitle())
            ->html($html);

        $this->mailer->send($email);

        $notification->markEmailSent();
        $this->em->flush();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function actionLink(Notification $notification): array
    {
        $base = rtrim($this->frontendUrl, '/');
        $id = $notification->getRelatedEntityId()?->toRfc4122();

        if ($id === null) {
            return [$base.'/dashboard', 'Open dashboard'];
        }

        return match ($notification->getRelatedEntityType()) {
            'LoanApplication' => [$base.'/loans/applications/'.$id, 'Review application'],
            'Loan' => [$base.'/loans/loans/'.$id, 'View loan'],
            default => [$base.'/notifications', 'Open notifications'],
        };
    }
}
