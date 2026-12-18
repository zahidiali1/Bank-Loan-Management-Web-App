<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use App\Entity\LoanOffer;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, LoanOffer|null>
 */
final class LoanOfferVoter extends Voter
{
    public const VIEW = 'LOAN_OFFER_VIEW';
    public const MANAGE = 'LOAN_OFFER_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::MANAGE], true)
            && ($subject === null || $subject instanceof LoanOffer);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof AppUser) {
            return false;
        }

        $role = $user->getRole();

        return match ($attribute) {
            // Spec: offers visible broadly; management restricted. Loan officers need to see offers when applying later.
            self::VIEW => in_array($role, [
                AppUser::ROLE_LOAN_OFFICER,
                AppUser::ROLE_CREDIT_ANALYST,
                AppUser::ROLE_LENDING_MANAGER,
                AppUser::ROLE_ADMIN,
            ], true),
            self::MANAGE => in_array($role, [AppUser::ROLE_LENDING_MANAGER, AppUser::ROLE_ADMIN], true),
            default => false,
        };
    }
}
