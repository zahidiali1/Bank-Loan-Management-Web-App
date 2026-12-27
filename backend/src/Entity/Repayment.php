<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RepaymentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: RepaymentRepository::class)]
#[ORM\Table(name: 'repayment')]
#[ORM\UniqueConstraint(name: 'uniq_repayment_reference', columns: ['reference'])]
#[ORM\Index(name: 'idx_repayment_loan_payment_date', columns: ['loan_id', 'payment_date'])]
#[ORM\Index(name: 'idx_repayment_recorded_by', columns: ['recorded_by_id'])]
#[UniqueEntity(fields: ['reference'], message: 'This reference is already used.')]
class Repayment
{
    public const METHOD_CASH = 'CASH';
    public const METHOD_BANK_TRANSFER = 'BANK_TRANSFER';
    public const METHOD_CARD = 'CARD';
    public const METHOD_CHECK = 'CHECK';
    public const METHOD_MOBILE_MONEY = 'MOBILE_MONEY';

    public const METHODS = [
        self::METHOD_CASH,
        self::METHOD_BANK_TRANSFER,
        self::METHOD_CARD,
        self::METHOD_CHECK,
        self::METHOD_MOBILE_MONEY,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'repayments')]
    #[ORM\JoinColumn(name: 'loan_id', nullable: false)]
    private ?Loan $loan = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'recorded_by_id', nullable: false)]
    private ?AppUser $recordedBy = null;

    #[ORM\Column(length: 40)]
    #[Assert\NotBlank]
    private string $reference = '';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $amount = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $principalAllocated = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $interestAllocated = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $feeAllocated = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $unallocatedAmount = '0.00';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $paymentDate;

    #[ORM\Column(length: 30)]
    #[Assert\Choice(choices: self::METHODS)]
    private string $method = self::METHOD_CASH;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, RepaymentAllocation> */
    #[ORM\OneToMany(targetEntity: RepaymentAllocation::class, mappedBy: 'repayment', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $allocations;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->paymentDate = new \DateTimeImmutable('today');
        $this->allocations = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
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

    public function getRecordedBy(): ?AppUser
    {
        return $this->recordedBy;
    }

    public function setRecordedBy(?AppUser $recordedBy): self
    {
        $this->recordedBy = $recordedBy;

        return $this;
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

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function setAmount(string $amount): self
    {
        $this->amount = $amount;

        return $this;
    }

    public function getPrincipalAllocated(): string
    {
        return $this->principalAllocated;
    }

    public function setPrincipalAllocated(string $principalAllocated): self
    {
        $this->principalAllocated = $principalAllocated;

        return $this;
    }

    public function getInterestAllocated(): string
    {
        return $this->interestAllocated;
    }

    public function setInterestAllocated(string $interestAllocated): self
    {
        $this->interestAllocated = $interestAllocated;

        return $this;
    }

    public function getFeeAllocated(): string
    {
        return $this->feeAllocated;
    }

    public function setFeeAllocated(string $feeAllocated): self
    {
        $this->feeAllocated = $feeAllocated;

        return $this;
    }

    public function getUnallocatedAmount(): string
    {
        return $this->unallocatedAmount;
    }

    public function setUnallocatedAmount(string $unallocatedAmount): self
    {
        $this->unallocatedAmount = $unallocatedAmount;

        return $this;
    }

    public function getPaymentDate(): \DateTimeImmutable
    {
        return $this->paymentDate;
    }

    public function setPaymentDate(\DateTimeImmutable $paymentDate): self
    {
        $this->paymentDate = $paymentDate;

        return $this;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function setMethod(string $method): self
    {
        $this->method = $method;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): self
    {
        $trimmed = $note !== null ? trim($note) : null;
        $this->note = $trimmed === '' || $trimmed === null ? null : $trimmed;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, RepaymentAllocation> */
    public function getAllocations(): Collection
    {
        return $this->allocations;
    }

    public function addAllocation(RepaymentAllocation $allocation): self
    {
        if (!$this->allocations->contains($allocation)) {
            $this->allocations->add($allocation);
            $allocation->setRepayment($this);
        }

        return $this;
    }
}
