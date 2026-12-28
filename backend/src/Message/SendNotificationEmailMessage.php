<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Asks the async worker to deliver a stored notification by email.
 */
final class SendNotificationEmailMessage
{
    public function __construct(
        public readonly string $notificationId,
    ) {
    }
}
