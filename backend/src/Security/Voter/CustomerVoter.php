<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, mixed>
 */
final class CustomerVoter extends Voter
{
    public const VIEW = 'CUSTOMER_VIEW';
    public const EDIT = 'CUSTOMER_EDIT';
    public const DELETE = 'CUSTOMER_DELETE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EDIT, self::DELETE], true);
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
            self::EDIT => in_array($role, [
                AppUser::ROLE_LOAN_OFFICER,
                AppUser::ROLE_LENDING_MANAGER,
                AppUser::ROLE_ADMIN,
            ], true),
            self::DELETE => in_array($role, [AppUser::ROLE_LENDING_MANAGER, AppUser::ROLE_ADMIN], true),
            default => false,
        };
    }
}
