<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CustomerRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: CustomerRepository::class)]
#[ORM\Table(name: 'customer')]
#[ORM\UniqueConstraint(name: 'uniq_customer_national_id', columns: ['national_id'])]
#[ORM\UniqueConstraint(name: 'uniq_customer_external_ref', columns: ['external_ref'])]
#[ORM\Index(name: 'idx_customer_name', columns: ['last_name', 'first_name'])]
#[ORM\Index(name: 'idx_customer_status', columns: ['status'])]
#[ORM\Index(name: 'idx_customer_created_by', columns: ['created_by_id'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['nationalId'], message: 'This national ID is already used.')]
#[UniqueEntity(fields: ['externalRef'], message: 'This external reference is already used.')]
class Customer
{
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_ARCHIVED = 'ARCHIVED';

    public const EMPLOYED = 'EMPLOYED';
    public const SELF_EMPLOYED = 'SELF_EMPLOYED';
    public const UNEMPLOYED = 'UNEMPLOYED';
    public const RETIRED = 'RETIRED';
    public const STUDENT = 'STUDENT';

    public const EMPLOYMENT_STATUSES = [
        self::EMPLOYED,
        self::SELF_EMPLOYED,
        self::UNEMPLOYED,
        self::RETIRED,
        self::STUDENT,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $externalRef = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private string $firstName = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private string $lastName = '';

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email]
    private ?string $email = null;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotBlank]
    private ?\DateTimeImmutable $dateOfBirth = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    private string $nationalId = '';

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $addressLine1 = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $addressLine2 = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private string $city = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private string $country = '';

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: self::EMPLOYMENT_STATUSES)]
    private string $employmentStatus = self::EMPLOYED;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $employerName = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    private string $monthlyIncome = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    private string $monthlyDebts = '0.00';

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 300, max: 850)]
    private ?int $creditScore = null;

    #[ORM\Column(length: 20, options: ['default' => self::STATUS_ACTIVE])]
    #[Assert\Choice(choices: [self::STATUS_ACTIVE, self::STATUS_ARCHIVED])]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'created_by_id', nullable: false)]
    private ?AppUser $createdBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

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
    public function getExternalRef(): ?string
    {
        return $this->externalRef;
    }
    public function setExternalRef(?string $externalRef): self
    {
        $this->externalRef = self::nullIfBlank($externalRef);
        return $this;
    }
    public function getFirstName(): string
    {
        return $this->firstName;
    }
    public function setFirstName(string $firstName): self
    {
        $this->firstName = trim($firstName);
        return $this;
    }
    public function getLastName(): string
    {
        return $this->lastName;
    }
    public function setLastName(string $lastName): self
    {
        $this->lastName = trim($lastName);
        return $this;
    }
    public function getEmail(): ?string
    {
        return $this->email;
    }
    public function setEmail(?string $email): self
    {
        $this->email = self::nullIfBlank($email !== null ? mb_strtolower(trim($email)) : null);
        return $this;
    }
    public function getPhone(): ?string
    {
        return $this->phone;
    }
    public function setPhone(?string $phone): self
    {
        $this->phone = self::nullIfBlank($phone);
        return $this;
    }
    public function getDateOfBirth(): ?\DateTimeImmutable
    {
        return $this->dateOfBirth;
    }
    public function setDateOfBirth(?\DateTimeImmutable $dateOfBirth): self
    {
        $this->dateOfBirth = $dateOfBirth;
        return $this;
    }
    public function getNationalId(): string
    {
        return $this->nationalId;
    }
    public function setNationalId(string $nationalId): self
    {
        $this->nationalId = trim($nationalId);
        return $this;
    }
    public function getAddressLine1(): string
    {
        return $this->addressLine1;
    }
    public function setAddressLine1(string $addressLine1): self
    {
        $this->addressLine1 = trim($addressLine1);
        return $this;
    }
    public function getAddressLine2(): ?string
    {
        return $this->addressLine2;
    }
    public function setAddressLine2(?string $addressLine2): self
    {
        $this->addressLine2 = self::nullIfBlank($addressLine2);
        return $this;
    }
    public function getCity(): string
    {
        return $this->city;
    }
    public function setCity(string $city): self
    {
        $this->city = trim($city);
        return $this;
    }
    public function getCountry(): string
    {
        return $this->country;
    }
    public function setCountry(string $country): self
    {
        $this->country = trim($country);
        return $this;
    }
    public function getEmploymentStatus(): string
    {
        return $this->employmentStatus;
    }
    public function setEmploymentStatus(string $employmentStatus): self
    {
        $this->employmentStatus = $employmentStatus;
        return $this;
    }
    public function getEmployerName(): ?string
    {
        return $this->employerName;
    }
    public function setEmployerName(?string $employerName): self
    {
        $this->employerName = self::nullIfBlank($employerName);
        return $this;
    }
    public function getMonthlyIncome(): string
    {
        return $this->monthlyIncome;
    }
    public function setMonthlyIncome(string $monthlyIncome): self
    {
        $this->monthlyIncome = $monthlyIncome;
        return $this;
    }
    public function getMonthlyDebts(): string
    {
        return $this->monthlyDebts;
    }
    public function setMonthlyDebts(string $monthlyDebts): self
    {
        $this->monthlyDebts = $monthlyDebts;
        return $this;
    }
    public function getCreditScore(): ?int
    {
        return $this->creditScore;
    }
    public function setCreditScore(?int $creditScore): self
    {
        $this->creditScore = $creditScore;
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
    public function getNotes(): ?string
    {
        return $this->notes;
    }
    public function setNotes(?string $notes): self
    {
        $this->notes = self::nullIfBlank($notes);
        return $this;
    }
    public function getCreatedBy(): ?AppUser
    {
        return $this->createdBy;
    }
    public function setCreatedBy(?AppUser $createdBy): self
    {
        $this->createdBy = $createdBy;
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
    public function getArchivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function archive(): void
    {
        $this->status = self::STATUS_ARCHIVED;
        $this->archivedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    private static function nullIfBlank(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
