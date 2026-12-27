<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CollateralRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CollateralRepository::class)]
#[ORM\Table(name: 'collateral')]
#[ORM\Index(name: 'idx_collateral_application', columns: ['application_id'])]
#[ORM\Index(name: 'idx_collateral_loan', columns: ['loan_id'])]
#[ORM\Index(name: 'idx_collateral_customer', columns: ['customer_id'])]
#[ORM\Index(name: 'idx_collateral_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class Collateral
{
    public const TYPE_PROPERTY = 'PROPERTY';
    public const TYPE_VEHICLE = 'VEHICLE';
    public const TYPE_DEPOSIT = 'DEPOSIT';
    public const TYPE_EQUIPMENT = 'EQUIPMENT';

    public const TYPES = [
        self::TYPE_PROPERTY,
        self::TYPE_VEHICLE,
        self::TYPE_DEPOSIT,
        self::TYPE_EQUIPMENT,
    ];

    public const STATUS_PLEDGED = 'PLEDGED';
    public const STATUS_RELEASED = 'RELEASED';
    public const STATUS_SEIZED = 'SEIZED';

    public const STATUSES = [
        self::STATUS_PLEDGED,
        self::STATUS_RELEASED,
        self::STATUS_SEIZED,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false)]
    private ?Customer $customer = null;

    #[ORM\ManyToOne(inversedBy: 'collaterals')]
    #[ORM\JoinColumn(name: 'application_id', nullable: true)]
    private ?LoanApplication $application = null;

    #[ORM\ManyToOne(inversedBy: 'collaterals')]
    #[ORM\JoinColumn(name: 'loan_id', nullable: true)]
    private ?Loan $loan = null;

    #[ORM\Column(length: 30)]
    #[Assert\Choice(choices: self::TYPES)]
    private string $type = self::TYPE_PROPERTY;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $description = '';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    #[Assert\PositiveOrZero]
    private string $estimatedValue = '0.00';

    #[ORM\Column(length: 3, options: ['default' => 'MAD'])]
    private string $currency = 'MAD';

    #[ORM\Column(length: 20, options: ['default' => self::STATUS_PLEDGED])]
    #[Assert\Choice(choices: self::STATUSES)]
    private string $status = self::STATUS_PLEDGED;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $pledgedAt;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $releasedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->pledgedAt = new \DateTimeImmutable('today');
    }

    public function getId(): Uuid
    {
        return $this->id;
    }
    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }
    public function setCustomer(?Customer $customer): self
    {
        $this->customer = $customer;
        return $this;
    }
    public function getApplication(): ?LoanApplication
    {
        return $this->application;
    }
    public function setApplication(?LoanApplication $application): self
    {
        $this->application = $application;
        return $this;
    }
    public function getLoan(): ?Loan
    {
        return $this->loan;
    }
    public function setLoan(?Loan $loan): self
    {
        $this->loan = $loan;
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
    public function getDescription(): string
    {
        return $this->description;
    }
    public function setDescription(string $description): self
    {
        $this->description = trim($description);
        return $this;
    }
    public function getEstimatedValue(): string
    {
        return $this->estimatedValue;
    }
    public function setEstimatedValue(string $estimatedValue): self
    {
        $this->estimatedValue = $estimatedValue;
        return $this;
    }
    public function getCurrency(): string
    {
        return $this->currency;
    }
    public function setCurrency(string $currency): self
    {
        $this->currency = strtoupper(trim($currency));
        return $this;
    }
    public function getStatus(): string
    {
        return $this->status;
    }
    public function setStatus(string $status): self
    {
        $this->status = $status;
        return $this;
    }
    public function getPledgedAt(): \DateTimeImmutable
    {
        return $this->pledgedAt;
    }
    public function setPledgedAt(\DateTimeImmutable $pledgedAt): self
    {
        $this->pledgedAt = $pledgedAt;
        return $this;
    }
    public function getReleasedAt(): ?\DateTimeImmutable
    {
        return $this->releasedAt;
    }
    public function setReleasedAt(?\DateTimeImmutable $releasedAt): self
    {
        $this->releasedAt = $releasedAt;
        return $this;
    }
    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
