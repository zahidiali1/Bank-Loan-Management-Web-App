<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\LoanApplicationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: LoanApplicationRepository::class)]
#[ORM\Table(name: 'loan_application')]
#[ORM\UniqueConstraint(name: 'uniq_loan_application_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_loan_application_status', columns: ['status'])]
#[ORM\Index(name: 'idx_loan_application_customer', columns: ['customer_id'])]
#[ORM\Index(name: 'idx_loan_application_offer', columns: ['loan_offer_id'])]
#[ORM\Index(name: 'idx_loan_application_submitted_by', columns: ['submitted_by_id'])]
#[ORM\Index(name: 'idx_loan_application_created_at', columns: ['created_at'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['reference'], message: 'This reference is already used.')]
class LoanApplication
{
    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_SUBMITTED = 'SUBMITTED';
    public const STATUS_UNDER_REVIEW = 'UNDER_REVIEW';
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_DISBURSED = 'DISBURSED';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_UNDER_REVIEW,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_DISBURSED,
    ];

    public const RECOMMENDATION_APPROVE = 'APPROVE';
    public const RECOMMENDATION_REJECT = 'REJECT';

    public const RECOMMENDATIONS = [
        self::RECOMMENDATION_APPROVE,
        self::RECOMMENDATION_REJECT,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank]
    private string $reference = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false)]
    private ?Customer $customer = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'loan_offer_id', nullable: false)]
    private ?LoanOffer $loanOffer = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'submitted_by_id', nullable: false)]
    private ?AppUser $submittedBy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'reviewed_by_id', nullable: true)]
    private ?AppUser $reviewedBy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'decided_by_id', nullable: true)]
    private ?AppUser $decidedBy = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    #[Assert\Positive]
    private string $requestedAmount = '0.00';

    #[ORM\Column(length: 3, options: ['default' => 'MAD'])]
    #[Assert\Regex(pattern: '/^[A-Z]{3}$/', message: 'Currency must be a 3-letter code.')]
    private string $currency = 'MAD';

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Positive]
    private int $requestedTermMonths = 1;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $purpose = '';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $monthlyIncomeSnapshot = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $monthlyDebtsSnapshot = '0.00';

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $creditScoreSnapshot = null;

    #[ORM\Column(length: 30, options: ['default' => self::STATUS_DRAFT])]
    #[Assert\Choice(choices: self::STATUSES)]
    private string $status = self::STATUS_DRAFT;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Choice(choices: self::RECOMMENDATIONS)]
    private ?string $analystRecommendation = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 0, max: 100)]
    private ?int $analystScore = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $decisionComment = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $reviewedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, ApplicationComment> */
    #[ORM\OneToMany(targetEntity: ApplicationComment::class, mappedBy: 'application', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $comments;

    /** @var Collection<int, Collateral> */
    #[ORM\OneToMany(targetEntity: Collateral::class, mappedBy: 'application', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $collaterals;

    #[ORM\OneToOne(mappedBy: 'application', targetEntity: Loan::class)]
    private ?Loan $loan = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->comments = new ArrayCollection();
        $this->collaterals = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }
    public function getReference(): string
    {
        return $this->reference;
    }
    public function setReference(string $reference): self
    {
        $this->reference = trim($reference);
        return $this;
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
    public function getLoanOffer(): ?LoanOffer
    {
        return $this->loanOffer;
    }
    public function setLoanOffer(?LoanOffer $loanOffer): self
    {
        $this->loanOffer = $loanOffer;
        return $this;
    }
    public function getSubmittedBy(): ?AppUser
    {
        return $this->submittedBy;
    }
    public function setSubmittedBy(?AppUser $submittedBy): self
    {
        $this->submittedBy = $submittedBy;
        return $this;
    }
    public function getReviewedBy(): ?AppUser
    {
        return $this->reviewedBy;
    }
    public function setReviewedBy(?AppUser $reviewedBy): self
    {
        $this->reviewedBy = $reviewedBy;
        return $this;
    }
    public function getDecidedBy(): ?AppUser
    {
        return $this->decidedBy;
    }
    public function setDecidedBy(?AppUser $decidedBy): self
    {
        $this->decidedBy = $decidedBy;
        return $this;
    }
    public function getRequestedAmount(): string
    {
        return $this->requestedAmount;
    }
    public function setRequestedAmount(string $requestedAmount): self
    {
        $this->requestedAmount = $requestedAmount;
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
    public function getRequestedTermMonths(): int
    {
        return $this->requestedTermMonths;
    }
    public function setRequestedTermMonths(int $requestedTermMonths): self
    {
        $this->requestedTermMonths = $requestedTermMonths;
        return $this;
    }
    public function getPurpose(): string
    {
        return $this->purpose;
    }
    public function setPurpose(string $purpose): self
    {
        $this->purpose = trim($purpose);
        return $this;
    }
    public function getMonthlyIncomeSnapshot(): string
    {
        return $this->monthlyIncomeSnapshot;
    }
    public function setMonthlyIncomeSnapshot(string $monthlyIncomeSnapshot): self
    {
        $this->monthlyIncomeSnapshot = $monthlyIncomeSnapshot;
        return $this;
    }
    public function getMonthlyDebtsSnapshot(): string
    {
        return $this->monthlyDebtsSnapshot;
    }
    public function setMonthlyDebtsSnapshot(string $monthlyDebtsSnapshot): self
    {
        $this->monthlyDebtsSnapshot = $monthlyDebtsSnapshot;
        return $this;
    }
    public function getCreditScoreSnapshot(): ?int
    {
        return $this->creditScoreSnapshot;
    }
    public function setCreditScoreSnapshot(?int $creditScoreSnapshot): self
    {
        $this->creditScoreSnapshot = $creditScoreSnapshot;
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
    public function getAnalystRecommendation(): ?string
    {
        return $this->analystRecommendation;
    }
    public function setAnalystRecommendation(?string $analystRecommendation): self
    {
        $this->analystRecommendation = $analystRecommendation;
        return $this;
    }
    public function getAnalystScore(): ?int
    {
        return $this->analystScore;
    }
    public function setAnalystScore(?int $analystScore): self
    {
        $this->analystScore = $analystScore;
        return $this;
    }
    public function getDecisionComment(): ?string
    {
        return $this->decisionComment;
    }
    public function setDecisionComment(?string $decisionComment): self
    {
        $this->decisionComment = self::nullIfBlank($decisionComment);
        return $this;
    }
    public function getSubmittedAt(): ?\DateTimeImmutable
    {
        return $this->submittedAt;
    }
    public function setSubmittedAt(?\DateTimeImmutable $submittedAt): self
    {
        $this->submittedAt = $submittedAt;
        return $this;
    }
    public function getReviewedAt(): ?\DateTimeImmutable
    {
        return $this->reviewedAt;
    }
    public function setReviewedAt(?\DateTimeImmutable $reviewedAt): self
    {
        $this->reviewedAt = $reviewedAt;
        return $this;
    }
    public function getDecidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }
    public function setDecidedAt(?\DateTimeImmutable $decidedAt): self
    {
        $this->decidedAt = $decidedAt;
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

    /** @return Collection<int, ApplicationComment> */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    public function addComment(ApplicationComment $comment): self
    {
        if (!$this->comments->contains($comment)) {
            $this->comments->add($comment);
            $comment->setApplication($this);
        }

        return $this;
    }

    /** @return Collection<int, Collateral> */
    public function getCollaterals(): Collection
    {
        return $this->collaterals;
    }

    public function addCollateral(Collateral $collateral): self
    {
        if (!$this->collaterals->contains($collateral)) {
            $this->collaterals->add($collateral);
            $collateral->setApplication($this);
        }

        return $this;
    }

    public function removeCollateral(Collateral $collateral): self
    {
        if ($this->collaterals->removeElement($collateral) && $collateral->getApplication() === $this) {
            $collateral->setApplication(null);
        }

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

    public function refreshSnapshots(): self
    {
        $customer = $this->customer;
        if ($customer instanceof Customer) {
            $this->monthlyIncomeSnapshot = $customer->getMonthlyIncome();
            $this->monthlyDebtsSnapshot = $customer->getMonthlyDebts();
            $this->creditScoreSnapshot = $customer->getCreditScore();
        }

        return $this;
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
