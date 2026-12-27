<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Entity\AppUser;
use App\Security\Voter\LoanVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class LoanVoterTest extends TestCase
{
    public function testLoanOfficerPermissions(): void
    {
        $voter = new LoanVoter();
        $token = $this->tokenFor(AppUser::ROLE_LOAN_OFFICER);

        self::assertSame(1, $voter->vote($token, null, [LoanVoter::VIEW]));
        self::assertSame(1, $voter->vote($token, null, [LoanVoter::CREATE]));
        self::assertSame(-1, $voter->vote($token, null, [LoanVoter::REVIEW]));
        self::assertSame(-1, $voter->vote($token, null, [LoanVoter::APPROVE]));
        self::assertSame(-1, $voter->vote($token, null, [LoanVoter::DISBURSE]));
        self::assertSame(1, $voter->vote($token, null, [LoanVoter::REPAY]));
    }

    public function testCreditAnalystPermissions(): void
    {
        $voter = new LoanVoter();
        $token = $this->tokenFor(AppUser::ROLE_CREDIT_ANALYST);

        self::assertSame(1, $voter->vote($token, null, [LoanVoter::VIEW]));
        self::assertSame(-1, $voter->vote($token, null, [LoanVoter::CREATE]));
        self::assertSame(1, $voter->vote($token, null, [LoanVoter::REVIEW]));
        self::assertSame(-1, $voter->vote($token, null, [LoanVoter::APPROVE]));
        self::assertSame(-1, $voter->vote($token, null, [LoanVoter::REPAY]));
    }

    public function testManagerPermissions(): void
    {
        $voter = new LoanVoter();
        $token = $this->tokenFor(AppUser::ROLE_LENDING_MANAGER);

        self::assertSame(1, $voter->vote($token, null, [LoanVoter::APPROVE]));
        self::assertSame(1, $voter->vote($token, null, [LoanVoter::DISBURSE]));
        self::assertSame(1, $voter->vote($token, null, [LoanVoter::REPAY]));
        self::assertSame(-1, $voter->vote($token, null, [LoanVoter::CREATE]));
    }

    private function tokenFor(string $role): UsernamePasswordToken
    {
        $user = new AppUser();
        $user->setEmail(strtolower($role).'@bank.local');
        $user->setFirstName('Test');
        $user->setLastName('User');
        $user->setRole($role);

        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }
}
