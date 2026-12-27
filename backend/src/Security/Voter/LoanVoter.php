<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, mixed>
 */
final class LoanVoter extends Voter
{
    public const VIEW = 'LOAN_VIEW';
    public const CREATE = 'LOAN_CREATE';
    public const REVIEW = 'LOAN_REVIEW';
    public const APPROVE = 'LOAN_APPROVE';
    public const DISBURSE = 'LOAN_DISBURSE';
    public const REPAY = 'LOAN_REPAY';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [
            self::VIEW,
            self::CREATE,
            self::REVIEW,
            self::APPROVE,
            self::DISBURSE,
            self::REPAY,
        ], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof AppUser) {
            return false;
        }

        $role = $user->getRole();

        return match ($attribute) {
            self::VIEW => in_array($role, [
                AppUser::ROLE_LOAN_OFFICER,
                AppUser::ROLE_CREDIT_ANALYST,
                AppUser::ROLE_LENDING_MANAGER,
                AppUser::ROLE_ADMIN,
            ], true),
            self::CREATE => in_array($role, [AppUser::ROLE_LOAN_OFFICER, AppUser::ROLE_ADMIN], true),
            self::REVIEW => in_array($role, [AppUser::ROLE_CREDIT_ANALYST, AppUser::ROLE_ADMIN], true),
            self::APPROVE, self::DISBURSE => in_array($role, [AppUser::ROLE_LENDING_MANAGER, AppUser::ROLE_ADMIN], true),
            self::REPAY => in_array($role, [
                AppUser::ROLE_LOAN_OFFICER,
                AppUser::ROLE_LENDING_MANAGER,
                AppUser::ROLE_ADMIN,
            ], true),
            default => false,
        };
    }
}
