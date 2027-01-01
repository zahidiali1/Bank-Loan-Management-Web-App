<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Validates customer CSV rows and imports them atomically.
 *
 * Expected columns use the API field names (also accepting spaces, underscores and
 * snake_case variants). Required headers: firstName, lastName, dateOfBirth,
 * nationalId, addressLine1, city, country, employmentStatus and monthlyIncome.
 */
final class CustomerImportService
{
    public const MAX_ROWS = 1000;

    public const TEMPLATE_HEADERS = [
        'externalRef',
        'firstName',
        'lastName',
        'email',
        'phone',
        'dateOfBirth',
        'nationalId',
        'addressLine1',
        'addressLine2',
        'city',
        'country',
        'employmentStatus',
        'employerName',
        'monthlyIncome',
        'monthlyDebts',
        'creditScore',
        'notes',
    ];

    private const REQUIRED_HEADERS = [
        'firstName',
        'lastName',
        'dateOfBirth',
        'nationalId',
        'addressLine1',
        'city',
        'country',
        'employmentStatus',
        'monthlyIncome',
    ];

    /** @var array<string, string> */
    private const HEADER_ALIASES = [
        'externalref' => 'externalRef',
        'firstname' => 'firstName',
        'lastname' => 'lastName',
        'email' => 'email',
        'phone' => 'phone',
        'dateofbirth' => 'dateOfBirth',
        'nationalid' => 'nationalId',
        'addressline1' => 'addressLine1',
        'addressline2' => 'addressLine2',
        'city' => 'city',
        'country' => 'country',
        'employmentstatus' => 'employmentStatus',
        'employername' => 'employerName',
        'monthlyincome' => 'monthlyIncome',
        'monthlydebts' => 'monthlyDebts',
        'creditscore' => 'creditScore',
        'status' => 'status',
        'notes' => 'notes',
    ];

    public function __construct(
        private readonly CsvImporter $csv,
        private readonly CustomerRepository $customers,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array{imported: int, errors: list<array{row: int, field: string, message: string}>}
     */
    public function import(string $content, AppUser $actor): array
    {
        try {
            $parsed = $this->csv->read($content);
        } catch (\InvalidArgumentException $exception) {
            return [
                'imported' => 0,
                'errors' => [[
                    'row' => 1,
                    'field' => 'file',
                    'message' => $exception->getMessage(),
                ]],
            ];
        }

        $headerFields = [];
        $seenHeaders = [];
        foreach ($parsed['headers'] as $index => $header) {
            $field = $this->canonicalHeader($header);
            if (null === $field || isset($seenHeaders[$field])) {
                continue;
            }
            $seenHeaders[$field] = true;
            $headerFields[$index] = $field;
        }

        $errors = [];
        $availableHeaders = array_values($headerFields);
        foreach (self::REQUIRED_HEADERS as $required) {
            if (!in_array($required, $availableHeaders, true)) {
                $errors[] = [
                    'row' => 1,
                    'field' => 'header',
                    'message' => sprintf('Missing required column: %s.', $required),
                ];
            }
        }
        if ([] !== $errors) {
            return ['imported' => 0, 'errors' => $errors];
        }

        if ([] === $parsed['records']) {
            return [
                'imported' => 0,
                'errors' => [[
                    'row' => 2,
                    'field' => 'file',
                    'message' => 'The CSV file contains no data rows.',
                ]],
            ];
        }
        if (count($parsed['records']) > self::MAX_ROWS) {
            return [
                'imported' => 0,
                'errors' => [[
                    'row' => 2,
                    'field' => 'file',
                    'message' => sprintf('The CSV file may contain at most %d rows.', self::MAX_ROWS),
                ]],
            ];
        }

        $customers = [];
        $seenNationalIds = [];
        $seenExternalRefs = [];
        $headerCount = count($parsed['headers']);

        foreach ($parsed['records'] as $record) {
            $line = $record['line'];
            $rowStart = count($errors);

            if (count($record['values']) > $headerCount) {
                foreach (array_slice($record['values'], $headerCount) as $extra) {
                    if ('' !== trim($extra)) {
                        $errors[] = [
                            'row' => $line,
                            'field' => 'row',
                            'message' => 'Row has more columns than the header.',
                        ];
                        break;
                    }
                }
            }

            $values = [];
            foreach ($headerFields as $index => $field) {
                $values[$field] = trim($record['values'][$index] ?? '');
            }

            $customer = $this->buildCustomer($values, $line, $errors, $seenNationalIds, $seenExternalRefs);
            if (null !== $customer && count($errors) === $rowStart) {
                $customer->setCreatedBy($actor);
                $customers[] = $customer;
            }
        }

        if ([] !== $errors) {
            return ['imported' => 0, 'errors' => $errors];
        }

        $this->em->wrapInTransaction(function () use ($customers): void {
            foreach ($customers as $customer) {
                $this->customers->save($customer, false);
            }
        });

        return ['imported' => count($customers), 'errors' => []];
    }

    /**
     * @param array<string, string> $values
     * @param list<array{row: int, field: string, message: string}> $errors
     * @param array<string, true> $seenNationalIds
     * @param array<string, true> $seenExternalRefs
     */
    private function buildCustomer(
        array $values,
        int $line,
        array &$errors,
        array &$seenNationalIds,
        array &$seenExternalRefs,
    ): ?Customer {
        $rowStart = count($errors);
        $requiredText = [
            'firstName' => 'First name is required.',
            'lastName' => 'Last name is required.',
            'nationalId' => 'National ID is required.',
            'addressLine1' => 'Address line 1 is required.',
            'city' => 'City is required.',
            'country' => 'Country is required.',
        ];
        foreach ($requiredText as $field => $message) {
            if ('' === ($values[$field] ?? '')) {
                $errors[] = ['row' => $line, 'field' => $field, 'message' => $message];
            }
        }

        $dateOfBirth = null;
        $rawDob = $values['dateOfBirth'] ?? '';
        if ('' === $rawDob) {
            $errors[] = ['row' => $line, 'field' => 'dateOfBirth', 'message' => 'Date of birth is required.'];
        } else {
            $dateOfBirth = \DateTimeImmutable::createFromFormat('!Y-m-d', $rawDob);
            $problems = \DateTimeImmutable::getLastErrors();
            if (!$dateOfBirth instanceof \DateTimeImmutable
                || $dateOfBirth->format('Y-m-d') !== $rawDob
                || ($problems !== false && ($problems['warning_count'] > 0 || $problems['error_count'] > 0))
            ) {
                $errors[] = ['row' => $line, 'field' => 'dateOfBirth', 'message' => 'Date of birth must be YYYY-MM-DD.'];
                $dateOfBirth = null;
            }
        }

        $employmentStatus = strtoupper($values['employmentStatus'] ?? '');
        if ('' === $employmentStatus) {
            $errors[] = ['row' => $line, 'field' => 'employmentStatus', 'message' => 'Employment status is required.'];
        } elseif (!in_array($employmentStatus, Customer::EMPLOYMENT_STATUSES, true)) {
            $errors[] = [
                'row' => $line,
                'field' => 'employmentStatus',
                'message' => 'Employment status must be one of: '.implode(', ', Customer::EMPLOYMENT_STATUSES).'.',
            ];
        }

        $monthlyIncome = $this->parseAmount(
            $values['monthlyIncome'] ?? '',
            $line,
            'monthlyIncome',
            'Monthly income',
            true,
            $errors,
        );
        $monthlyDebts = $this->parseAmount(
            $values['monthlyDebts'] ?? '',
            $line,
            'monthlyDebts',
            'Monthly debts',
            false,
            $errors,
        );

        $email = $values['email'] ?? '';
        if ('' !== $email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = ['row' => $line, 'field' => 'email', 'message' => 'Email is invalid.'];
        }

        $creditScore = null;
        $rawScore = $values['creditScore'] ?? '';
        if ('' !== $rawScore) {
            if (preg_match('/^-?\d+$/', $rawScore)) {
                $score = (int) $rawScore;
                if ($score < 300 || $score > 850) {
                    $errors[] = ['row' => $line, 'field' => 'creditScore', 'message' => 'Credit score must be between 300 and 850.'];
                } else {
                    $creditScore = $score;
                }
            } else {
                $errors[] = ['row' => $line, 'field' => 'creditScore', 'message' => 'Credit score must be an integer.'];
            }
        }

        $status = strtoupper($values['status'] ?? '');
        if ('' === $status) {
            $status = Customer::STATUS_ACTIVE;
        } elseif (!in_array($status, [Customer::STATUS_ACTIVE, Customer::STATUS_ARCHIVED], true)) {
            $errors[] = ['row' => $line, 'field' => 'status', 'message' => 'Status must be ACTIVE or ARCHIVED.'];
        }

        $nationalId = $values['nationalId'] ?? '';
        if ('' !== $nationalId) {
            if (isset($seenNationalIds[$nationalId])) {
                $errors[] = ['row' => $line, 'field' => 'nationalId', 'message' => 'This national ID is duplicated in the CSV file.'];
            } else {
                $seenNationalIds[$nationalId] = true;
                $existing = $this->customers->findOneBy(['nationalId' => $nationalId]);
                if (null !== $existing) {
                    $errors[] = ['row' => $line, 'field' => 'nationalId', 'message' => 'This national ID is already used.'];
                }
            }
        }

        $lengthLimits = [
            'externalRef' => 30,
            'firstName' => 100,
            'lastName' => 100,
            'email' => 180,
            'phone' => 30,
            'nationalId' => 50,
            'addressLine1' => 255,
            'addressLine2' => 255,
            'city' => 100,
            'country' => 100,
            'employerName' => 150,
        ];
        $lengthLabels = [
            'externalRef' => 'External reference',
            'firstName' => 'First name',
            'lastName' => 'Last name',
            'email' => 'Email',
            'phone' => 'Phone',
            'nationalId' => 'National ID',
            'addressLine1' => 'Address line 1',
            'addressLine2' => 'Address line 2',
            'city' => 'City',
            'country' => 'Country',
            'employerName' => 'Employer name',
        ];
        foreach ($lengthLimits as $field => $limit) {
            if (mb_strlen($values[$field] ?? '') > $limit) {
                $errors[] = [
                    'row' => $line,
                    'field' => $field,
                    'message' => sprintf('%s must be at most %d characters.', $lengthLabels[$field], $limit),
                ];
            }
        }

        $externalRef = $values['externalRef'] ?? '';
        if ('' !== $externalRef) {
            if (isset($seenExternalRefs[$externalRef])) {
                $errors[] = ['row' => $line, 'field' => 'externalRef', 'message' => 'This external reference is duplicated in the CSV file.'];
            } else {
                $seenExternalRefs[$externalRef] = true;
                $existing = $this->customers->findOneBy(['externalRef' => $externalRef]);
                if (null !== $existing) {
                    $errors[] = ['row' => $line, 'field' => 'externalRef', 'message' => 'This external reference is already used.'];
                }
            }
        }

        if (count($errors) > $rowStart) {
            return null;
        }

        $customer = new Customer();
        $customer->setFirstName($values['firstName']);
        $customer->setLastName($values['lastName']);
        $customer->setEmail('' === $email ? null : $email);
        $customer->setPhone($values['phone'] ?? null);
        $customer->setDateOfBirth($dateOfBirth?->setTime(0, 0));
        $customer->setNationalId($nationalId);
        $customer->setExternalRef($externalRef);
        $customer->setAddressLine1($values['addressLine1']);
        $customer->setAddressLine2($values['addressLine2'] ?? null);
        $customer->setCity($values['city']);
        $customer->setCountry($values['country']);
        $customer->setEmploymentStatus($employmentStatus);
        $customer->setEmployerName($values['employerName'] ?? null);
        $customer->setMonthlyIncome((string) $monthlyIncome);
        $customer->setMonthlyDebts((string) $monthlyDebts);
        $customer->setCreditScore($creditScore);
        $customer->setNotes($values['notes'] ?? null);
        if (Customer::STATUS_ARCHIVED === $status) {
            $customer->archive();
        }

        return $customer;
    }

    /**
     * @param list<array{row: int, field: string, message: string}> $errors
     */
    private function parseAmount(
        string $raw,
        int $line,
        string $field,
        string $label,
        bool $required,
        array &$errors,
    ): ?string {
        if ('' === $raw) {
            if ($required) {
                $errors[] = ['row' => $line, 'field' => $field, 'message' => $label.' is required.'];

                return null;
            }

            return '0.00';
        }

        $normalized = $raw;
        if (preg_match('/^\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?$/', $normalized)) {
            $normalized = str_replace(',', '', $normalized);
        }
        if (!preg_match('/^-?\d+(?:\.\d{1,2})?$/', $normalized)) {
            $errors[] = [
                'row' => $line,
                'field' => $field,
                'message' => $label.' must be a number with at most 2 decimals.',
            ];

            return null;
        }

        $amount = bcadd($normalized, '0', 2);
        if (bccomp($amount, '0', 2) < 0) {
            $errors[] = ['row' => $line, 'field' => $field, 'message' => $label.' must be zero or greater.'];

            return null;
        }
        if (bccomp($amount, '999999999999.99', 2) > 0) {
            $errors[] = ['row' => $line, 'field' => $field, 'message' => $label.' is too large.'];

            return null;
        }

        return $amount;
    }

    private function canonicalHeader(string $header): ?string
    {
        $key = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', $header));

        return self::HEADER_ALIASES[$key] ?? null;
    }
}
