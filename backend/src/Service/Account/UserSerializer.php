<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\AppUser;
use Symfony\Component\HttpFoundation\RequestStack;

final class UserSerializer
{
    private const ROLE_TITLES = [
        AppUser::ROLE_LOAN_OFFICER => 'Loan Officer',
        AppUser::ROLE_CREDIT_ANALYST => 'Credit Analyst',
        AppUser::ROLE_LENDING_MANAGER => 'Lending Manager',
        AppUser::ROLE_ADMIN => 'Admin',
    ];

    public const ROLE_RESPONSIBILITIES = [
        AppUser::ROLE_LOAN_OFFICER => 'Manages customer records and loan applications, submits applications for review, disburses approved loans and records repayments.',
        AppUser::ROLE_CREDIT_ANALYST => 'Reviews loan applications and customer risk, and records recommendations for lending decisions.',
        AppUser::ROLE_LENDING_MANAGER => 'Approves or rejects loan applications, disburses approved loans and oversees the lending team.',
        AppUser::ROLE_ADMIN => 'Administers user accounts, loan products and system settings, with oversight of all lending operations.',
    ];

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(AppUser $user): array
    {
        $request = $this->requestStack->getCurrentRequest();
        $baseUrl = $request?->getSchemeAndHttpHost() ?? '';
        $picture = $user->getProfilePicture();

        return [
            'id' => (string) $user->getId(),
            'email' => $user->getEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'fullName' => $user->getFullName(),
            'phone' => $user->getPhone(),
            'role' => $user->getRole(),
            'roles' => $user->getRoles(),
            'jobTitle' => self::ROLE_TITLES[$user->getRole()] ?? $user->getRole(),
            'jobResponsibilities' => self::ROLE_RESPONSIBILITIES[$user->getRole()] ?? '',
            'twoFactorEnabled' => $user->isTotpAuthenticationEnabled(),
            'language' => $user->getLanguage(),
            'displayCurrency' => $user->getDisplayCurrency(),
            'notificationChannel' => $user->getNotificationChannel(),
            'profilePictureUrl' => $picture !== null ? $baseUrl.'/'.$picture : null,
        ];
    }
}
