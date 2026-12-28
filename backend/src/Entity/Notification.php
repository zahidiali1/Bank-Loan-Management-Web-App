<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\NotificationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'notification')]
#[ORM\Index(name: 'idx_notification_recipient_read_created', columns: ['recipient_id', 'is_read', 'created_at'])]
#[ORM\Index(name: 'idx_notification_type', columns: ['type'])]
class Notification
{
    public const TYPE_APPLICATION_SUBMITTED = 'APPLICATION_SUBMITTED';
    public const TYPE_APPLICATION_UNDER_REVIEW = 'APPLICATION_UNDER_REVIEW';
    public const TYPE_APPLICATION_APPROVED = 'APPLICATION_APPROVED';
    public const TYPE_APPLICATION_REJECTED = 'APPLICATION_REJECTED';
    public const TYPE_LOAN_DISBURSED = 'LOAN_DISBURSED';
    public const TYPE_REPAYMENT_RECORDED = 'REPAYMENT_RECORDED';
    public const TYPE_PAYMENT_DUE = 'PAYMENT_DUE';
    public const TYPE_INSTALLMENT_OVERDUE = 'INSTALLMENT_OVERDUE';

    public const TYPES = [
        self::TYPE_APPLICATION_SUBMITTED,
        self::TYPE_APPLICATION_UNDER_REVIEW,
        self::TYPE_APPLICATION_APPROVED,
        self::TYPE_APPLICATION_REJECTED,
        self::TYPE_LOAN_DISBURSED,
        self::TYPE_REPAYMENT_RECORDED,
        self::TYPE_PAYMENT_DUE,
        self::TYPE_INSTALLMENT_OVERDUE,
    ];

    public const CHANNEL_IN_APP = 'IN_APP';
    public const CHANNEL_EMAIL = 'EMAIL';
    public const CHANNEL_BOTH = 'BOTH';

    public const CHANNELS = [
        self::CHANNEL_IN_APP,
        self::CHANNEL_EMAIL,
        self::CHANNEL_BOTH,
    ];

    /** Channels that surface a notification in the in-app notification centre. */
    public const IN_APP_CHANNELS = [
        self::CHANNEL_IN_APP,
        self::CHANNEL_BOTH,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'recipient_id', nullable: false)]
    private ?AppUser $recipient = null;

    #[ORM\Column(length: 50)]
    private string $type = self::TYPE_APPLICATION_SUBMITTED;

    #[ORM\Column(length: 160)]
    private string $title = '';

    #[ORM\Column(type: Types::TEXT)]
    private string $message = '';

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $relatedEntityType = null;

    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?Uuid $relatedEntityId = null;

    #[ORM\Column(length: 20, options: ['default' => self::CHANNEL_IN_APP])]
    private string $channel = self::CHANNEL_IN_APP;

    #[ORM\Column(name: 'is_read', options: ['default' => false])]
    private bool $isRead = false;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $emailSentAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getRecipient(): ?AppUser
    {
        return $this->recipient;
    }

    public function setRecipient(AppUser $recipient): self
    {
        $this->recipient = $recipient;

        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = mb_substr(trim($title), 0, 160);

        return $this;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function setMessage(string $message): self
    {
        $this->message = trim($message);

        return $this;
    }

    public function getRelatedEntityType(): ?string
    {
        return $this->relatedEntityType;
    }

    public function setRelatedEntityType(?string $relatedEntityType): self
    {
        $value = $relatedEntityType !== null ? trim($relatedEntityType) : null;
        $this->relatedEntityType = $value === '' ? null : $value;

        return $this;
    }

    public function getRelatedEntityId(): ?Uuid
    {
        return $this->relatedEntityId;
    }

    public function setRelatedEntityId(?Uuid $relatedEntityId): self
    {
        $this->relatedEntityId = $relatedEntityId;

        return $this;
    }

    public function getChannel(): string
    {
        return $this->channel;
    }

    public function setChannel(string $channel): self
    {
        $normalized = strtoupper(trim($channel));
        $this->channel = in_array($normalized, self::CHANNELS, true)
            ? $normalized
            : self::CHANNEL_IN_APP;

        return $this;
    }

    public function isRead(): bool
    {
        return $this->isRead;
    }

    public function markRead(?\DateTimeImmutable $at = null): self
    {
        if (!$this->isRead) {
            $this->isRead = true;
            $this->readAt = $at ?? new \DateTimeImmutable();
        }

        return $this;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function getEmailSentAt(): ?\DateTimeImmutable
    {
        return $this->emailSentAt;
    }

    public function markEmailSent(?\DateTimeImmutable $at = null): self
    {
        if ($this->emailSentAt === null) {
            $this->emailSentAt = $at ?? new \DateTimeImmutable();
        }

        return $this;
    }

    public function isVisibleInApp(): bool
    {
        return in_array($this->channel, self::IN_APP_CHANNELS, true);
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
