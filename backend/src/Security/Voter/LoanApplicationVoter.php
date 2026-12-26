<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use App\Entity\LoanApplication;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Permissions for loan applications follow the README role matrix:
 * officers/managers/admin create; analysts/managers/admin review; managers/admin decide.
 *
 * @extends Voter<string, LoanApplication|null>
 */
final class LoanApplicationVoter extends Voter
{
    public const VIEW = 'LOAN_APPLICATION_VIEW';
    public const CREATE = 'LOAN_APPLICATION_CREATE';
    public const REVIEW = 'LOAN_APPLICATION_REVIEW';
    public const APPROVE = 'LOAN_APPLICATION_APPROVE';
    public const COMMENT = 'LOAN_APPLICATION_COMMENT';
    public const COLLATERAL = 'LOAN_APPLICATION_COLLATERAL';

    private const ATTRIBUTES = [
        self::VIEW,
        self::CREATE,
        self::REVIEW,
        self::APPROVE,
        self::COMMENT,
        self::COLLATERAL,
    ];

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, self::ATTRIBUTES, true)
            && ($subject === null || $subject instanceof LoanApplication);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof AppUser) {
            return false;
        }

        $role = $user->getRole();

        return match ($attribute) {
            self::VIEW, self::COMMENT => in_array($role, [
                AppUser::ROLE_LOAN_OFFICER,
                AppUser::ROLE_CREDIT_ANALYST,
                AppUser::ROLE_LENDING_MANAGER,
                AppUser::ROLE_ADMIN,
            ], true),
            self::CREATE, self::COLLATERAL => in_array($role, [
                AppUser::ROLE_LOAN_OFFICER,
                AppUser::ROLE_LENDING_MANAGER,
                AppUser::ROLE_ADMIN,
            ], true),
            self::REVIEW => in_array($role, [
                AppUser::ROLE_CREDIT_ANALYST,
                AppUser::ROLE_LENDING_MANAGER,
                AppUser::ROLE_ADMIN,
            ], true),
            self::APPROVE => in_array($role, [
                AppUser::ROLE_LENDING_MANAGER,
                AppUser::ROLE_ADMIN,
            ], true),
            default => false,
        };
    }
}
