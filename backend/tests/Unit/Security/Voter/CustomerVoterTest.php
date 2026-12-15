<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Entity\AppUser;
use App\Security\Voter\CustomerVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class CustomerVoterTest extends TestCase
{
    public function testLoanOfficerCanViewAndEditButNotDelete(): void
    {
        $voter = new CustomerVoter();
        $token = $this->tokenFor(AppUser::ROLE_LOAN_OFFICER);

        self::assertSame(1, $voter->vote($token, null, [CustomerVoter::VIEW]));
        self::assertSame(1, $voter->vote($token, null, [CustomerVoter::EDIT]));
        self::assertSame(-1, $voter->vote($token, null, [CustomerVoter::DELETE]));
    }

    public function testCreditAnalystCanOnlyView(): void
    {
        $voter = new CustomerVoter();
        $token = $this->tokenFor(AppUser::ROLE_CREDIT_ANALYST);

        self::assertSame(1, $voter->vote($token, null, [CustomerVoter::VIEW]));
        self::assertSame(-1, $voter->vote($token, null, [CustomerVoter::EDIT]));
        self::assertSame(-1, $voter->vote($token, null, [CustomerVoter::DELETE]));
    }

    public function testManagerCanDelete(): void
    {
        $voter = new CustomerVoter();
        $token = $this->tokenFor(AppUser::ROLE_LENDING_MANAGER);

        self::assertSame(1, $voter->vote($token, null, [CustomerVoter::VIEW]));
        self::assertSame(1, $voter->vote($token, null, [CustomerVoter::EDIT]));
        self::assertSame(1, $voter->vote($token, null, [CustomerVoter::DELETE]));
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
