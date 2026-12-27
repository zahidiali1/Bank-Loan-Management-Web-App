<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Loan;

use App\Service\Loan\RepaymentAllocator;
use PHPUnit\Framework\TestCase;

final class RepaymentAllocatorTest extends TestCase
{
    public function testAllocatesFeeThenInterestThenPrincipalAcrossOldestFirst(): void
    {
        $result = (new RepaymentAllocator())->allocate('150.00', [
            ['fee' => '5.00', 'interest' => '10.00', 'principal' => '100.00'],
            ['fee' => '0.00', 'interest' => '10.00', 'principal' => '100.00'],
            ['fee' => '0.00', 'interest' => '10.00', 'principal' => '100.00'],
        ]);

        self::assertSame([
            ['fee' => '5.00', 'interest' => '10.00', 'principal' => '100.00'],
            ['fee' => '0.00', 'interest' => '10.00', 'principal' => '25.00'],
            ['fee' => '0.00', 'interest' => '0.00', 'principal' => '0.00'],
        ], $result['allocations']);
        self::assertSame('0.00', $result['unallocated']);
    }

    public function testPartialPaymentStopsInsideFirstInstallment(): void
    {
        $result = (new RepaymentAllocator())->allocate('12.00', [
            ['fee' => '5.00', 'interest' => '10.00', 'principal' => '100.00'],
            ['fee' => '0.00', 'interest' => '10.00', 'principal' => '100.00'],
        ]);

        self::assertSame(['fee' => '5.00', 'interest' => '7.00', 'principal' => '0.00'], $result['allocations'][0]);
        self::assertSame(['fee' => '0.00', 'interest' => '0.00', 'principal' => '0.00'], $result['allocations'][1]);
        self::assertSame('0.00', $result['unallocated']);
    }

    public function testOverpaymentIsReportedAsUnallocated(): void
    {
        $result = (new RepaymentAllocator())->allocate('500.00', [
            ['fee' => '5.00', 'interest' => '10.00', 'principal' => '100.00'],
            ['fee' => '0.00', 'interest' => '10.00', 'principal' => '100.00'],
        ]);

        self::assertSame(['fee' => '5.00', 'interest' => '10.00', 'principal' => '100.00'], $result['allocations'][0]);
        self::assertSame(['fee' => '0.00', 'interest' => '10.00', 'principal' => '100.00'], $result['allocations'][1]);
        self::assertSame('275.00', $result['unallocated']);
    }

    public function testZeroPaymentAndMissingObligationsAreSafe(): void
    {
        $allocator = new RepaymentAllocator();

        $result = $allocator->allocate('0.00', [
            ['fee' => '5.00', 'interest' => '10.00', 'principal' => '100.00'],
        ]);
        self::assertSame(['fee' => '0.00', 'interest' => '0.00', 'principal' => '0.00'], $result['allocations'][0]);
        self::assertSame('0.00', $result['unallocated']);

        $empty = $allocator->allocate('25.00', []);
        self::assertSame([], $empty['allocations']);
        self::assertSame('25.00', $empty['unallocated']);
    }

    public function testNegativePaymentIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new RepaymentAllocator())->allocate('-1.00', []);
    }
}
