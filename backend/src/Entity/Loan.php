<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\LoanRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: LoanRepository::class)]
#[ORM\Table(name: 'loan')]
#[ORM\UniqueConstraint(name: 'uniq_loan_reference', columns: ['reference'])]
#[ORM\UniqueConstraint(name: 'uniq_loan_application', columns: ['application_id'])]
#[ORM\Index(name: 'idx_loan_customer', columns: ['customer_id'])]
#[ORM\Index(name: 'idx_loan_status', columns: ['status'])]
#[ORM\Index(name: 'idx_loan_next_due_date', columns: ['next_due_date'])]
#[ORM\Index(name: 'idx_loan_disbursed_at', columns: ['disbursed_at'])]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['reference'], message: 'This reference is already used.')]
class Loan
{
    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_CLOSED = 'CLOSED';
    public const STATUS_OVERDUE = 'OVERDUE';
    public const STATUS_DEFAULTED = 'DEFAULTED';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_CLOSED,
        self::STATUS_OVERDUE,
        self::STATUS_DEFAULTED,
    ];

    public const PAYMENT_ANNUITY = 'ANNUITY';
    public const PAYMENT_DECLINING_BALANCE = 'DECLINING_BALANCE';

    public const PAYMENT_METHODS = [
        self::PAYMENT_ANNUITY,
        self::PAYMENT_DECLINING_BALANCE,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank]
    private string $reference = '';

    #[ORM\OneToOne(inversedBy: 'loan')]
    #[ORM\JoinColumn(name: 'application_id', nullable: false)]
    private ?LoanApplication $application = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false)]
    private ?Customer $customer = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'loan_offer_id', nullable: false)]
    private ?LoanOffer $loanOffer = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'disbursed_by_id', nullable: false)]
    private ?AppUser $disbursedBy = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $principalAmount = '0.00';

    #[ORM\Column(length: 3, options: ['default' => 'MAD'])]
    #[Assert\Regex(pattern: '/^[A-Z]{3}$/', message: 'Currency must be a 3-letter code.')]
    private string $currency = 'MAD';

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2)]
    private string $annualInterestRate = '0.00';

    #[ORM\Column(type: Types::SMALLINT)]
    private int $termMonths = 1;

    #[ORM\Column(length: 20, options: ['default' => self::PAYMENT_ANNUITY])]
    #[Assert\Choice(choices: self::PAYMENT_METHODS)]
    private string $paymentMethod = self::PAYMENT_ANNUITY;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $monthlyPayment = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $totalInterest = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $totalCost = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $outstandingPrincipal = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $outstandingInterest = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $outstandingFees = '0.00';

    #[ORM\Column(length: 20, options: ['default' => self::STATUS_ACTIVE])]
    #[Assert\Choice(choices: self::STATUSES)]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $disbursedAt;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $nextDueDate = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, Installment> */
    #[ORM\OneToMany(targetEntity: Installment::class, mappedBy: 'loan', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['sequenceNumber' => 'ASC'])]
    private Collection $installments;

    /** @var Collection<int, Repayment> */
    #[ORM\OneToMany(targetEntity: Repayment::class, mappedBy: 'loan', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $repayments;

    /** @var Collection<int, Collateral> */
    #[ORM\OneToMany(targetEntity: Collateral::class, mappedBy: 'loan')]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $collaterals;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $now = new \DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->disbursedAt = $now;
        $this->installments = new ArrayCollection();
        $this->repayments = new ArrayCollection();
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

    public function getApplication(): ?LoanApplication
    {
        return $this->application;
    }

    public function setApplication(?LoanApplication $application): self
    {
        $this->application = $application;
        if ($application instanceof LoanApplication && $application->getLoan() !== $this) {
            $application->setLoan($this);
        }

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

    public function getDisbursedBy(): ?AppUser
    {
        return $this->disbursedBy;
    }

    public function setDisbursedBy(?AppUser $disbursedBy): self
    {
        $this->disbursedBy = $disbursedBy;

        return $this;
    }

    public function getPrincipalAmount(): string
    {
        return $this->principalAmount;
    }

    public function setPrincipalAmount(string $principalAmount): self
    {
        $this->principalAmount = $principalAmount;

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

    public function getAnnualInterestRate(): string
    {
        return $this->annualInterestRate;
    }

    public function setAnnualInterestRate(string $annualInterestRate): self
    {
        $this->annualInterestRate = $annualInterestRate;

        return $this;
    }

    public function getTermMonths(): int
    {
        return $this->termMonths;
    }

    public function setTermMonths(int $termMonths): self
    {
        $this->termMonths = $termMonths;

        return $this;
    }

    public function getPaymentMethod(): string
    {
        return $this->paymentMethod;
    }

    public function setPaymentMethod(string $paymentMethod): self
    {
        $this->paymentMethod = $paymentMethod;

        return $this;
    }

    public function getMonthlyPayment(): string
    {
        return $this->monthlyPayment;
    }

    public function setMonthlyPayment(string $monthlyPayment): self
    {
        $this->monthlyPayment = $monthlyPayment;

        return $this;
    }

    public function getTotalInterest(): string
    {
        return $this->totalInterest;
    }

    public function setTotalInterest(string $totalInterest): self
    {
        $this->totalInterest = $totalInterest;

        return $this;
    }

    public function getTotalCost(): string
    {
        return $this->totalCost;
    }

    public function setTotalCost(string $totalCost): self
    {
        $this->totalCost = $totalCost;

        return $this;
    }

    public function getOutstandingPrincipal(): string
    {
        return $this->outstandingPrincipal;
    }

    public function setOutstandingPrincipal(string $outstandingPrincipal): self
    {
        $this->outstandingPrincipal = $outstandingPrincipal;

        return $this;
    }

    public function getOutstandingInterest(): string
    {
        return $this->outstandingInterest;
    }

    public function setOutstandingInterest(string $outstandingInterest): self
    {
        $this->outstandingInterest = $outstandingInterest;

        return $this;
    }

    public function getOutstandingFees(): string
    {
        return $this->outstandingFees;
    }

    public function setOutstandingFees(string $outstandingFees): self
    {
        $this->outstandingFees = $outstandingFees;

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

    public function getDisbursedAt(): \DateTimeImmutable
    {
        return $this->disbursedAt;
    }

    public function setDisbursedAt(\DateTimeImmutable $disbursedAt): self
    {
        $this->disbursedAt = $disbursedAt;

        return $this;
    }

    public function getNextDueDate(): ?\DateTimeImmutable
    {
        return $this->nextDueDate;
    }

    public function setNextDueDate(?\DateTimeImmutable $nextDueDate): self
    {
        $this->nextDueDate = $nextDueDate;

        return $this;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function setClosedAt(?\DateTimeImmutable $closedAt): self
    {
        $this->closedAt = $closedAt;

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

    /** @return Collection<int, Installment> */
    public function getInstallments(): Collection
    {
        return $this->installments;
    }

    public function addInstallment(Installment $installment): self
    {
        if (!$this->installments->contains($installment)) {
            $this->installments->add($installment);
            $installment->setLoan($this);
        }

        return $this;
    }

    /** @return Collection<int, Repayment> */
    public function getRepayments(): Collection
    {
        return $this->repayments;
    }

    public function addRepayment(Repayment $repayment): self
    {
        if (!$this->repayments->contains($repayment)) {
            $this->repayments->add($repayment);
            $repayment->setLoan($this);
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
            $collateral->setLoan($this);
        }

        return $this;
    }

    /**
     * Recomputes outstanding balances, next due date and standing from the schedule.
     */
    public function refreshStanding(): void
    {
        $outstandingPrincipal = '0.00';
        $outstandingInterest = '0.00';
        $outstandingFees = '0.00';
        $nextDue = null;
        $hasOverdue = false;
        $allSettled = true;

        foreach ($this->installments as $installment) {
            $outstandingPrincipal = bcadd($outstandingPrincipal, $installment->getRemainingPrincipal(), 2);
            $outstandingInterest = bcadd($outstandingInterest, $installment->getRemainingInterest(), 2);
            $outstandingFees = bcadd($outstandingFees, $installment->getRemainingFee(), 2);

            if (bccomp($installment->getRemainingTotal(), '0', 2) > 0) {
                $allSettled = false;
                if ($nextDue === null || $installment->getDueDate() < $nextDue) {
                    $nextDue = $installment->getDueDate();
                }
                if ($installment->getStatus() === Installment::STATUS_OVERDUE) {
                    $hasOverdue = true;
                }
            }
        }

        $this->outstandingPrincipal = $outstandingPrincipal;
        $this->outstandingInterest = $outstandingInterest;
        $this->outstandingFees = $outstandingFees;
        $this->nextDueDate = $nextDue;

        if ($allSettled) {
            $this->status = self::STATUS_CLOSED;
            $this->closedAt ??= new \DateTimeImmutable();
        } elseif ($hasOverdue) {
            $this->status = self::STATUS_OVERDUE;
            $this->closedAt = null;
        } else {
            $this->status = self::STATUS_ACTIVE;
            $this->closedAt = null;
        }
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
