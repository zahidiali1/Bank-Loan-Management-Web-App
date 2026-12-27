<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\InstallmentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: InstallmentRepository::class)]
#[ORM\Table(name: 'installment')]
#[ORM\UniqueConstraint(name: 'uniq_installment_loan_sequence', columns: ['loan_id', 'sequence_number'])]
#[ORM\Index(name: 'idx_installment_loan_status', columns: ['loan_id', 'status'])]
#[ORM\Index(name: 'idx_installment_due_status', columns: ['due_date', 'status'])]
#[ORM\Index(name: 'idx_installment_status', columns: ['status'])]
#[ORM\HasLifecycleCallbacks]
class Installment
{
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_PARTIAL = 'PARTIAL';
    public const STATUS_PAID = 'PAID';
    public const STATUS_OVERDUE = 'OVERDUE';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PARTIAL,
        self::STATUS_PAID,
        self::STATUS_OVERDUE,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'installments')]
    #[ORM\JoinColumn(name: 'loan_id', nullable: false)]
    private ?Loan $loan = null;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Positive]
    private int $sequenceNumber = 1;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dueDate;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $principalDue = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $interestDue = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $feeDue = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $totalDue = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $principalPaid = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $interestPaid = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $feePaid = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2)]
    private string $remainingBalance = '0.00';

    #[ORM\Column(length: 20, options: ['default' => self::STATUS_PENDING])]
    #[Assert\Choice(choices: self::STATUSES)]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $daysOverdue = 0;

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
        $this->dueDate = $now;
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

    public function getSequenceNumber(): int
    {
        return $this->sequenceNumber;
    }

    public function setSequenceNumber(int $sequenceNumber): self
    {
        $this->sequenceNumber = $sequenceNumber;

        return $this;
    }

    public function getDueDate(): \DateTimeImmutable
    {
        return $this->dueDate;
    }

    public function setDueDate(\DateTimeImmutable $dueDate): self
    {
        $this->dueDate = $dueDate;

        return $this;
    }

    public function getPrincipalDue(): string
    {
        return $this->principalDue;
    }

    public function setPrincipalDue(string $principalDue): self
    {
        $this->principalDue = $principalDue;

        return $this;
    }

    public function getInterestDue(): string
    {
        return $this->interestDue;
    }

    public function setInterestDue(string $interestDue): self
    {
        $this->interestDue = $interestDue;

        return $this;
    }

    public function getFeeDue(): string
    {
        return $this->feeDue;
    }

    public function setFeeDue(string $feeDue): self
    {
        $this->feeDue = $feeDue;

        return $this;
    }

    public function getTotalDue(): string
    {
        return $this->totalDue;
    }

    public function setTotalDue(string $totalDue): self
    {
        $this->totalDue = $totalDue;

        return $this;
    }

    public function getPrincipalPaid(): string
    {
        return $this->principalPaid;
    }

    public function setPrincipalPaid(string $principalPaid): self
    {
        $this->principalPaid = $principalPaid;

        return $this;
    }

    public function getInterestPaid(): string
    {
        return $this->interestPaid;
    }

    public function setInterestPaid(string $interestPaid): self
    {
        $this->interestPaid = $interestPaid;

        return $this;
    }

    public function getFeePaid(): string
    {
        return $this->feePaid;
    }

    public function setFeePaid(string $feePaid): self
    {
        $this->feePaid = $feePaid;

        return $this;
    }

    public function getRemainingBalance(): string
    {
        return $this->remainingBalance;
    }

    public function setRemainingBalance(string $remainingBalance): self
    {
        $this->remainingBalance = $remainingBalance;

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

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function setPaidAt(?\DateTimeImmutable $paidAt): self
    {
        $this->paidAt = $paidAt;

        return $this;
    }

    public function getDaysOverdue(): int
    {
        return $this->daysOverdue;
    }

    public function setDaysOverdue(int $daysOverdue): self
    {
        $this->daysOverdue = $daysOverdue;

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

    public function getRemainingFee(): string
    {
        return self::nonNegative(bcsub($this->feeDue, $this->feePaid, 2));
    }

    public function getRemainingInterest(): string
    {
        return self::nonNegative(bcsub($this->interestDue, $this->interestPaid, 2));
    }

    public function getRemainingPrincipal(): string
    {
        return self::nonNegative(bcsub($this->principalDue, $this->principalPaid, 2));
    }

    public function getRemainingTotal(): string
    {
        return bcadd(bcadd($this->getRemainingFee(), $this->getRemainingInterest(), 2), $this->getRemainingPrincipal(), 2);
    }

    public function getPaidTotal(): string
    {
        return bcadd(bcadd($this->feePaid, $this->interestPaid, 2), $this->principalPaid, 2);
    }

    public function applyPayment(string $fee, string $interest, string $principal, \DateTimeImmutable $today): void
    {
        $this->feePaid = bcadd($this->feePaid, $fee, 2);
        $this->interestPaid = bcadd($this->interestPaid, $interest, 2);
        $this->principalPaid = bcadd($this->principalPaid, $principal, 2);
        $this->refreshStatus($today);
    }

    public function refreshStatus(\DateTimeImmutable $today): void
    {
        $day = $today->setTime(0, 0);
        if (bccomp($this->getRemainingTotal(), '0', 2) <= 0) {
            $this->status = self::STATUS_PAID;
            $this->daysOverdue = 0;
            if ($this->paidAt === null) {
                $this->paidAt = new \DateTimeImmutable();
            }

            return;
        }

        $this->paidAt = null;
        if ($this->dueDate < $day) {
            $this->status = self::STATUS_OVERDUE;
            $this->daysOverdue = (int) $this->dueDate->diff($day)->days;

            return;
        }

        $this->daysOverdue = 0;
        $paid = bcadd(bcadd($this->feePaid, $this->interestPaid, 2), $this->principalPaid, 2);
        $this->status = bccomp($paid, '0', 2) > 0 ? self::STATUS_PARTIAL : self::STATUS_PENDING;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    private static function nonNegative(string $value): string
    {
        return bccomp($value, '0', 2) < 0 ? '0.00' : bcadd($value, '0', 2);
    }
}
