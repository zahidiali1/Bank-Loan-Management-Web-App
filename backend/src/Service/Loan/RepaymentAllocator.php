<?php

declare(strict_types=1);

namespace App\Service\Loan;

/**
 * Pure allocation math: a payment is applied fee -> interest -> principal,
 * walking the obligations in the order they are given (oldest installment first).
 */
final class RepaymentAllocator
{
    /**
     * @param list<array{fee: string, interest: string, principal: string}> $obligations
     *
     * @return array{
     *     allocations: list<array{fee: string, interest: string, principal: string}>,
     *     unallocated: string
     * }
     */
    public function allocate(string $amount, array $obligations): array
    {
        $remaining = bcadd($amount, '0', 2);
        if (bccomp($remaining, '0', 2) < 0) {
            throw new \InvalidArgumentException('Payment amount cannot be negative.');
        }

        $allocations = [];
        foreach ($obligations as $obligation) {
            $fee = $this->take($remaining, $obligation['fee']);
            $remaining = bcsub($remaining, $fee, 2);

            $interest = $this->take($remaining, $obligation['interest']);
            $remaining = bcsub($remaining, $interest, 2);

            $principal = $this->take($remaining, $obligation['principal']);
            $remaining = bcsub($remaining, $principal, 2);

            $allocations[] = ['fee' => $fee, 'interest' => $interest, 'principal' => $principal];
        }

        return ['allocations' => $allocations, 'unallocated' => bcadd($remaining, '0', 2)];
    }

    private function take(string $remaining, string $due): string
    {
        $due = bcadd($due, '0', 2);
        if (bccomp($due, '0', 2) <= 0 || bccomp($remaining, '0', 2) <= 0) {
            return '0.00';
        }

        return bccomp($remaining, $due, 2) >= 0 ? $due : bcadd($remaining, '0', 2);
    }
}
