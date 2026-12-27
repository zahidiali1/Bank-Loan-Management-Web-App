<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\RepaymentAllocationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: RepaymentAllocationRepository::class)]
#[ORM\Table(name: 'repayment_allocation')]
#[ORM\UniqueConstraint(name: 'uniq_repayment_allocation', columns: ['repayment_id', 'installment_id'])]
#[ORM\Index(name: 'idx_repayment_allocation_installment', columns: ['installment_id'])]
class RepaymentAllocation
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'allocations')]
    #[ORM\JoinColumn(name: 'repayment_id', nullable: false)]
    private ?Repayment $repayment = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'installment_id', nullable: false)]
    private ?Installment $installment = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $principalAmount = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $interestAmount = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 14, scale: 2, options: ['default' => '0.00'])]
    private string $feeAmount = '0.00';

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

    public function getRepayment(): ?Repayment
    {
        return $this->repayment;
    }

    public function setRepayment(?Repayment $repayment): self
    {
        $this->repayment = $repayment;

        return $this;
    }

    public function getInstallment(): ?Installment
    {
        return $this->installment;
    }

    public function setInstallment(?Installment $installment): self
    {
        $this->installment = $installment;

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

    public function getInterestAmount(): string
    {
        return $this->interestAmount;
    }

    public function setInterestAmount(string $interestAmount): self
    {
        $this->interestAmount = $interestAmount;

        return $this;
    }

    public function getFeeAmount(): string
    {
        return $this->feeAmount;
    }

    public function setFeeAmount(string $feeAmount): self
    {
        $this->feeAmount = $feeAmount;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
