<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Voter;

use App\Entity\AppUser;
use App\Security\Voter\LoanApplicationVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class LoanApplicationVoterTest extends TestCase
{
    private const ATTRIBUTES = [
        LoanApplicationVoter::VIEW,
        LoanApplicationVoter::CREATE,
        LoanApplicationVoter::REVIEW,
        LoanApplicationVoter::APPROVE,
        LoanApplicationVoter::COMMENT,
        LoanApplicationVoter::COLLATERAL,
    ];

    public function testLoanOfficerPermissions(): void
    {
        $voter = new LoanApplicationVoter();
        $token = $this->tokenFor(AppUser::ROLE_LOAN_OFFICER);

        self::assertSame(1, $voter->vote($token, null, [LoanApplicationVoter::VIEW]));
        self::assertSame(1, $voter->vote($token, null, [LoanApplicationVoter::CREATE]));
        self::assertSame(1, $voter->vote($token, null, [LoanApplicationVoter::COMMENT]));
        self::assertSame(1, $voter->vote($token, null, [LoanApplicationVoter::COLLATERAL]));
        self::assertSame(-1, $voter->vote($token, null, [LoanApplicationVoter::REVIEW]));
        self::assertSame(-1, $voter->vote($token, null, [LoanApplicationVoter::APPROVE]));
    }

    public function testCreditAnalystPermissions(): void
    {
        $voter = new LoanApplicationVoter();
        $token = $this->tokenFor(AppUser::ROLE_CREDIT_ANALYST);

        self::assertSame(1, $voter->vote($token, null, [LoanApplicationVoter::VIEW]));
        self::assertSame(1, $voter->vote($token, null, [LoanApplicationVoter::REVIEW]));
        self::assertSame(1, $voter->vote($token, null, [LoanApplicationVoter::COMMENT]));
        self::assertSame(-1, $voter->vote($token, null, [LoanApplicationVoter::CREATE]));
        self::assertSame(-1, $voter->vote($token, null, [LoanApplicationVoter::APPROVE]));
        self::assertSame(-1, $voter->vote($token, null, [LoanApplicationVoter::COLLATERAL]));
    }

    public function testManagerAndAdminPermissions(): void
    {
        $voter = new LoanApplicationVoter();
        foreach ([AppUser::ROLE_LENDING_MANAGER, AppUser::ROLE_ADMIN] as $role) {
            $token = $this->tokenFor($role);
            foreach (self::ATTRIBUTES as $attribute) {
                self::assertSame(1, $voter->vote($token, null, [$attribute]), $role.' should be allowed '.$attribute);
            }
        }
    }

    public function testAnonymousIsDeniedAndUnknownAttributeIsAbstained(): void
    {
        $voter = new LoanApplicationVoter();
        $token = $this->tokenFor(AppUser::ROLE_ADMIN);

        self::assertSame(0, $voter->vote($token, null, ['UNKNOWN_ATTRIBUTE']));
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
