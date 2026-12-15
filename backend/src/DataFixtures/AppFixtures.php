<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\AppUser;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $users = [
            ['admin@bank.local', 'Admin', 'User', AppUser::ROLE_ADMIN],
            ['manager@bank.local', 'Morgan', 'Manager', AppUser::ROLE_LENDING_MANAGER],
            ['analyst@bank.local', 'Casey', 'Analyst', AppUser::ROLE_CREDIT_ANALYST],
            ['officer@bank.local', 'Olivia', 'Officer', AppUser::ROLE_LOAN_OFFICER],
        ];

        foreach ($users as [$email, $firstName, $lastName, $role]) {
            $user = new AppUser();
            $user->setEmail($email);
            $user->setFirstName($firstName);
            $user->setLastName($lastName);
            $user->setRole($role);
            $user->setIsActive(true);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, 'Password123!'));
            $manager->persist($user);
        }

        $manager->flush();
    }
}
