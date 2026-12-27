<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\LoanOffer;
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
            ['admin@bank.local', 'Admin', 'User', AppUser::ROLE_ADMIN, '+212600000010'],
            ['manager@bank.local', 'Morgan', 'Manager', AppUser::ROLE_LENDING_MANAGER, '+212600000011'],
            ['analyst@bank.local', 'Casey', 'Analyst', AppUser::ROLE_CREDIT_ANALYST, '+212600000012'],
            ['officer@bank.local', 'Olivia', 'Officer', AppUser::ROLE_LOAN_OFFICER, '+212600000013'],
        ];

        foreach ($users as [$email, $firstName, $lastName, $role, $phone]) {
            $user = new AppUser();
            $user->setEmail($email);
            $user->setFirstName($firstName);
            $user->setLastName($lastName);
            $user->setRole($role);
            $user->setPhone($phone);
            $user->setIsActive(true);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, 'Password123!'));
            $manager->persist($user);
        }

        $manager->flush();

        $officer = $manager->getRepository(AppUser::class)->findOneBy(['email' => 'officer@bank.local']);

        $customer = new Customer();
        $customer->setFirstName('Sara');
        $customer->setLastName('El Amrani');
        $customer->setEmail('sara.elamrani@example.com');
        $customer->setPhone('+212600000001');
        $customer->setDateOfBirth(new \DateTimeImmutable('1992-05-14'));
        $customer->setNationalId('MA123456');
        $customer->setAddressLine1('10 Rue Atlas');
        $customer->setCity('Casablanca');
        $customer->setCountry('Morocco');
        $customer->setEmploymentStatus(Customer::EMPLOYED);
        $customer->setEmployerName('Atlas Telecom');
        $customer->setMonthlyIncome('12000.00');
        $customer->setMonthlyDebts('1500.00');
        $customer->setCreditScore(720);
        $customer->setCreatedBy($officer);
        $manager->persist($customer);

        $offer = new LoanOffer();
        $offer->setName('Personal Flex');
        $offer->setSlug('personal-flex');
        $offer->setType(LoanOffer::TYPE_PERSONAL);
        $offer->setCurrency('MAD');
        $offer->setDescription('Flexible personal loan for salaried customers.');
        $offer->setAnnualInterestRate('7.50');
        $offer->setMinAmount('5000.00');
        $offer->setMaxAmount('200000.00');
        $offer->setMinTermMonths(6);
        $offer->setMaxTermMonths(60);
        $offer->setProcessingFeeRate('1.00');
        $offer->setMinMonthlyIncome('4000.00');
        $offer->setMaxDebtToIncomeRatio('40.00');
        $offer->setMinCreditScore(600);
        $offer->setMinAge(21);
        $offer->setEmploymentRequired(true);
        $manager->persist($offer);

        $manager->flush();
    }
}
