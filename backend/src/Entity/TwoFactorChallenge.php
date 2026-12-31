<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TwoFactorChallengeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: TwoFactorChallengeRepository::class)]
#[ORM\Table(name: 'two_factor_challenge')]
#[ORM\Index(name: 'idx_two_factor_challenge_user_purpose', columns: ['user_id', 'purpose', 'created_at'])]
#[ORM\Index(name: 'idx_two_factor_challenge_expires', columns: ['expires_at'])]
class TwoFactorChallenge
{
    public const PURPOSE_LOGIN = 'LOGIN';
    public const PURPOSE_ENABLE = 'ENABLE';
    public const PURPOSE_DISABLE = 'DISABLE';

    public const PURPOSES = [
        self::PURPOSE_LOGIN,
        self::PURPOSE_ENABLE,
        self::PURPOSE_DISABLE,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: AppUser::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private AppUser $user;

    #[ORM\Column(length: 20)]
    private string $purpose;

    #[ORM\Column(length: 255)]
    private string $codeHash;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $attempts = 0;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 5])]
    private int $maxAttempts = 5;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $consumedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        AppUser $user,
        string $purpose,
        string $codeHash,
        \DateTimeImmutable $expiresAt,
        int $maxAttempts = 5,
        ?\DateTimeImmutable $createdAt = null,
    ) {
        if (!in_array($purpose, self::PURPOSES, true)) {
            throw new \InvalidArgumentException('Unsupported two-factor challenge purpose.');
        }

        $this->id = Uuid::v7();
        $this->user = $user;
        $this->purpose = $purpose;
        $this->codeHash = $codeHash;
        $this->maxAttempts = max(1, $maxAttempts);
        $this->expiresAt = $expiresAt;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): AppUser
    {
        return $this->user;
    }

    public function getPurpose(): string
    {
        return $this->purpose;
    }

    public function getCodeHash(): string
    {
        return $this->codeHash;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getConsumedAt(): ?\DateTimeImmutable
    {
        return $this->consumedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isConsumed(): bool
    {
        return null !== $this->consumedAt;
    }

    public function isExpiredAt(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }

    public function hasReachedMaxAttempts(): bool
    {
        return $this->attempts >= $this->maxAttempts;
    }

    public function recordFailedAttempt(): void
    {
        ++$this->attempts;
    }

    public function markConsumed(?\DateTimeImmutable $at = null): void
    {
        if (null === $this->consumedAt) {
            $this->consumedAt = $at ?? new \DateTimeImmutable();
        }
    }
}
