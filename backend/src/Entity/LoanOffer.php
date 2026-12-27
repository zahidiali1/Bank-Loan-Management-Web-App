<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\LoanOfferRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: LoanOfferRepository::class)]
#[ORM\Table(name: 'loan_offer')]
#[ORM\UniqueConstraint(name: 'uniq_loan_offer_slug', columns: ['slug'])]
#[ORM\Index(name: 'idx_loan_offer_type_active', columns: ['type', 'is_active'])]
#[ORM\Index(name: 'idx_loan_offer_is_active', columns: ['is_active'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['slug'], message: 'This slug is already used.')]
class LoanOffer
{
    public const TYPE_PERSONAL = 'PERSONAL';
    public const TYPE_HOME = 'HOME';
    public const TYPE_AUTO = 'AUTO';
    public const TYPE_BUSINESS = 'BUSINESS';

    public const TYPES = [self::TYPE_PERSONAL, self::TYPE_HOME, self::TYPE_AUTO, self::TYPE_BUSINESS];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column(length: 140)]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Slug must be lowercase letters, numbers, and hyphens.')]
    private string $slug = '';

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: self::TYPES)]
    private string $type = self::TYPE_PERSONAL;

    #[ORM\Column(length: 3, options: ['default' => 'MAD'])]
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^[A-Z]{3}$/', message: 'Currency must be a 3-letter code.')]
    private string $currency = 'MAD';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    private string $annualInterestRate = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    private string $minAmount = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    private string $maxAmount = '0.00';

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    private int $minTermMonths = 1;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    private int $maxTermMonths = 1;

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, options: ['default' => '0.00'])]
    #[Assert\PositiveOrZero]
    private string $processingFeeRate = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    #[Assert\PositiveOrZero]
    private string $processingFeeFixed = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?string $minMonthlyIncome = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?string $maxDebtToIncomeRatio = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 300, max: 850)]
    private ?int $minCreditScore = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\PositiveOrZero]
    private ?int $minAge = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $employmentRequired = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $collateralRequired = false;

    #[ORM\Column(options: ['default' => true])]
    private bool $isActive = true;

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
    }

    public function getId(): Uuid
    {
        return $this->id;
    }
    public function getName(): string
    {
        return $this->name;
    }
    public function setName(string $name): self
    {
        $this->name = trim($name);
        return $this;
    }
    public function getSlug(): string
    {
        return $this->slug;
    }
    public function setSlug(string $slug): self
    {
        $this->slug = trim(mb_strtolower($slug));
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
    public function getCurrency(): string
    {
        return $this->currency;
    }
    public function setCurrency(string $v): self
    {
        $this->currency = strtoupper(trim($v));
        return $this;
    }
    public function getDescription(): ?string
    {
        return $this->description;
    }
    public function setDescription(?string $description): self
    {
        $v = $description !== null ? trim($description) : null;
        $this->description = $v === '' ? null : $v;
        return $this;
    }
    public function getAnnualInterestRate(): string
    {
        return $this->annualInterestRate;
    }
    public function setAnnualInterestRate(string $v): self
    {
        $this->annualInterestRate = $v;
        return $this;
    }
    public function getMinAmount(): string
    {
        return $this->minAmount;
    }
    public function setMinAmount(string $v): self
    {
        $this->minAmount = $v;
        return $this;
    }
    public function getMaxAmount(): string
    {
        return $this->maxAmount;
    }
    public function setMaxAmount(string $v): self
    {
        $this->maxAmount = $v;
        return $this;
    }
    public function getMinTermMonths(): int
    {
        return $this->minTermMonths;
    }
    public function setMinTermMonths(int $v): self
    {
        $this->minTermMonths = $v;
        return $this;
    }
    public function getMaxTermMonths(): int
    {
        return $this->maxTermMonths;
    }
    public function setMaxTermMonths(int $v): self
    {
        $this->maxTermMonths = $v;
        return $this;
    }
    public function getProcessingFeeRate(): string
    {
        return $this->processingFeeRate;
    }
    public function setProcessingFeeRate(string $v): self
    {
        $this->processingFeeRate = $v;
        return $this;
    }
    public function getProcessingFeeFixed(): string
    {
        return $this->processingFeeFixed;
    }
    public function setProcessingFeeFixed(string $v): self
    {
        $this->processingFeeFixed = $v;
        return $this;
    }
    public function getMinMonthlyIncome(): ?string
    {
        return $this->minMonthlyIncome;
    }
    public function setMinMonthlyIncome(?string $v): self
    {
        $this->minMonthlyIncome = $v;
        return $this;
    }
    public function getMaxDebtToIncomeRatio(): ?string
    {
        return $this->maxDebtToIncomeRatio;
    }
    public function setMaxDebtToIncomeRatio(?string $v): self
    {
        $this->maxDebtToIncomeRatio = $v;
        return $this;
    }
    public function getMinCreditScore(): ?int
    {
        return $this->minCreditScore;
    }
    public function setMinCreditScore(?int $v): self
    {
        $this->minCreditScore = $v;
        return $this;
    }
    public function getMinAge(): ?int
    {
        return $this->minAge;
    }
    public function setMinAge(?int $v): self
    {
        $this->minAge = $v;
        return $this;
    }
    public function isEmploymentRequired(): bool
    {
        return $this->employmentRequired;
    }
    public function setEmploymentRequired(bool $v): self
    {
        $this->employmentRequired = $v;
        return $this;
    }
    public function isCollateralRequired(): bool
    {
        return $this->collateralRequired;
    }
    public function setCollateralRequired(bool $v): self
    {
        $this->collateralRequired = $v;
        return $this;
    }
    public function isActive(): bool
    {
        return $this->isActive;
    }
    public function setIsActive(bool $v): self
    {
        $this->isActive = $v;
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
