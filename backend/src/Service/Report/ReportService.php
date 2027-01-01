<?php

declare(strict_types=1);

namespace App\Service\Report;

use App\Entity\Customer;
use App\Entity\Loan;
use App\Repository\CustomerRepository;
use App\Repository\LoanRepository;
use App\Repository\RepaymentRepository;
use App\Service\Dashboard\KpiService;
use App\Service\Dashboard\ReportingCurrencyConverter;

/**
 * Assembles the report overview and tabular data used by CSV, PDF and the reports screen.
 */
final class ReportService
{
    /** @var list<array{key: string, label: string}> */
    private const CUSTOMER_COLUMNS = [
        ['key' => 'externalRef', 'label' => 'External reference'],
        ['key' => 'firstName', 'label' => 'First name'],
        ['key' => 'lastName', 'label' => 'Last name'],
        ['key' => 'email', 'label' => 'Email'],
        ['key' => 'phone', 'label' => 'Phone'],
        ['key' => 'dateOfBirth', 'label' => 'Date of birth'],
        ['key' => 'nationalId', 'label' => 'National ID'],
        ['key' => 'addressLine1', 'label' => 'Address line 1'],
        ['key' => 'addressLine2', 'label' => 'Address line 2'],
        ['key' => 'city', 'label' => 'City'],
        ['key' => 'country', 'label' => 'Country'],
        ['key' => 'employmentStatus', 'label' => 'Employment status'],
        ['key' => 'employerName', 'label' => 'Employer'],
        ['key' => 'monthlyIncome', 'label' => 'Monthly income'],
        ['key' => 'monthlyDebts', 'label' => 'Monthly debts'],
        ['key' => 'creditScore', 'label' => 'Credit score'],
        ['key' => 'status', 'label' => 'Status'],
        ['key' => 'notes', 'label' => 'Notes'],
        ['key' => 'createdAt', 'label' => 'Created at'],
        ['key' => 'archivedAt', 'label' => 'Archived at'],
    ];

    /** @var list<array{key: string, label: string}> */
    private const LOAN_COLUMNS = [
        ['key' => 'reference', 'label' => 'Loan reference'],
        ['key' => 'status', 'label' => 'Status'],
        ['key' => 'currency', 'label' => 'Currency'],
        ['key' => 'principalAmount', 'label' => 'Principal amount'],
        ['key' => 'annualInterestRate', 'label' => 'Annual interest rate (%)'],
        ['key' => 'termMonths', 'label' => 'Term (months)'],
        ['key' => 'paymentMethod', 'label' => 'Payment method'],
        ['key' => 'monthlyPayment', 'label' => 'Monthly payment'],
        ['key' => 'totalInterest', 'label' => 'Total interest'],
        ['key' => 'totalCost', 'label' => 'Total cost'],
        ['key' => 'outstandingPrincipal', 'label' => 'Outstanding principal'],
        ['key' => 'outstandingInterest', 'label' => 'Outstanding interest'],
        ['key' => 'outstandingFees', 'label' => 'Outstanding fees'],
        ['key' => 'disbursedAt', 'label' => 'Disbursed at'],
        ['key' => 'nextDueDate', 'label' => 'Next due date'],
        ['key' => 'closedAt', 'label' => 'Closed at'],
        ['key' => 'customerName', 'label' => 'Customer'],
        ['key' => 'customerNationalId', 'label' => 'Customer national ID'],
        ['key' => 'loanOfferName', 'label' => 'Loan offer'],
        ['key' => 'applicationReference', 'label' => 'Application reference'],
        ['key' => 'disbursedByName', 'label' => 'Disbursed by'],
    ];

    /** @var list<array{key: string, label: string}> */
    private const REPAYMENT_COLUMNS = [
        ['key' => 'reference', 'label' => 'Receipt reference'],
        ['key' => 'paymentDate', 'label' => 'Payment date'],
        ['key' => 'amount', 'label' => 'Amount'],
        ['key' => 'principalAllocated', 'label' => 'Principal allocated'],
        ['key' => 'interestAllocated', 'label' => 'Interest allocated'],
        ['key' => 'feeAllocated', 'label' => 'Fees allocated'],
        ['key' => 'unallocatedAmount', 'label' => 'Unallocated amount'],
        ['key' => 'method', 'label' => 'Method'],
        ['key' => 'loanReference', 'label' => 'Loan reference'],
        ['key' => 'loanCurrency', 'label' => 'Loan currency'],
        ['key' => 'customerName', 'label' => 'Customer'],
        ['key' => 'customerNationalId', 'label' => 'Customer national ID'],
        ['key' => 'recordedByName', 'label' => 'Recorded by'],
        ['key' => 'note', 'label' => 'Note'],
        ['key' => 'createdAt', 'label' => 'Created at'],
    ];

    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly LoanRepository $loans,
        private readonly RepaymentRepository $repayments,
        private readonly KpiService $kpis,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $customerCounts = $this->customers->countByStatus();
        $loanCounts = $this->loans->countByStatus();

        return [
            'generatedAt' => (new \DateTimeImmutable())->format(DATE_ATOM),
            'currency' => ReportingCurrencyConverter::REPORTING_CURRENCY,
            'kpis' => $this->kpis->getKpis(),
            'customers' => [
                'total' => array_sum($customerCounts),
                'active' => $customerCounts[Customer::STATUS_ACTIVE] ?? 0,
                'archived' => $customerCounts[Customer::STATUS_ARCHIVED] ?? 0,
            ],
            'loans' => [
                'total' => array_sum($loanCounts),
                'active' => $loanCounts[Loan::STATUS_ACTIVE] ?? 0,
                'closed' => $loanCounts[Loan::STATUS_CLOSED] ?? 0,
                'overdue' => $loanCounts[Loan::STATUS_OVERDUE] ?? 0,
                'defaulted' => $loanCounts[Loan::STATUS_DEFAULTED] ?? 0,
            ],
            'repayments' => [
                'total' => $this->repayments->count([]),
            ],
        ];
    }

    /**
     * @return array{
     *     title: string,
     *     columns: list<array{key: string, label: string}>,
     *     pdfColumns: list<array{key: string, label: string}>,
     *     rows: list<array<string, scalar|null>>,
     *     filters: list<array{label: string, value: string}>
     * }
     */
    public function customers(?string $status = null): array
    {
        $rows = array_map(function (Customer $customer): array {
            return [
                'externalRef' => $customer->getExternalRef() ?? '',
                'firstName' => $customer->getFirstName(),
                'lastName' => $customer->getLastName(),
                'customerName' => trim($customer->getFirstName().' '.$customer->getLastName()),
                'email' => $customer->getEmail() ?? '',
                'phone' => $customer->getPhone() ?? '',
                'dateOfBirth' => $customer->getDateOfBirth()?->format('Y-m-d') ?? '',
                'nationalId' => $customer->getNationalId(),
                'addressLine1' => $customer->getAddressLine1(),
                'addressLine2' => $customer->getAddressLine2() ?? '',
                'city' => $customer->getCity(),
                'country' => $customer->getCountry(),
                'employmentStatus' => $customer->getEmploymentStatus(),
                'employerName' => $customer->getEmployerName() ?? '',
                'monthlyIncome' => $this->money($customer->getMonthlyIncome()),
                'monthlyDebts' => $this->money($customer->getMonthlyDebts()),
                'creditScore' => $customer->getCreditScore(),
                'status' => $customer->getStatus(),
                'notes' => $customer->getNotes() ?? '',
                'createdAt' => $customer->getCreatedAt()->format(DATE_ATOM),
                'archivedAt' => $customer->getArchivedAt()?->format(DATE_ATOM) ?? '',
            ];
        }, $this->customers->findForReport($status));

        return [
            'title' => 'Customers report',
            'columns' => self::CUSTOMER_COLUMNS,
            'pdfColumns' => [
                ['key' => 'nationalId', 'label' => 'National ID'],
                ['key' => 'customerName', 'label' => 'Customer'],
                ['key' => 'email', 'label' => 'Email'],
                ['key' => 'phone', 'label' => 'Phone'],
                ['key' => 'city', 'label' => 'City'],
                ['key' => 'country', 'label' => 'Country'],
                ['key' => 'employmentStatus', 'label' => 'Employment status'],
                ['key' => 'monthlyIncome', 'label' => 'Monthly income'],
                ['key' => 'status', 'label' => 'Status'],
            ],
            'rows' => $rows,
            'filters' => [[
                'label' => 'Status',
                'value' => null === $status || '' === $status ? 'All statuses' : $this->humanize($status),
            ]],
        ];
    }

    /**
     * @return array{
     *     title: string,
     *     columns: list<array{key: string, label: string}>,
     *     pdfColumns: list<array{key: string, label: string}>,
     *     rows: list<array<string, scalar|null>>,
     *     filters: list<array{label: string, value: string}>
     * }
     */
    public function loans(?string $status = null): array
    {
        $rows = array_map(function (Loan $loan): array {
            $customer = $loan->getCustomer();
            $offer = $loan->getLoanOffer();
            $application = $loan->getApplication();
            $disbursedBy = $loan->getDisbursedBy();

            return [
                'reference' => $loan->getReference(),
                'status' => $loan->getStatus(),
                'currency' => $loan->getCurrency(),
                'principalAmount' => $this->money($loan->getPrincipalAmount()),
                'annualInterestRate' => $this->money($loan->getAnnualInterestRate()),
                'termMonths' => $loan->getTermMonths(),
                'paymentMethod' => $loan->getPaymentMethod(),
                'monthlyPayment' => $this->money($loan->getMonthlyPayment()),
                'totalInterest' => $this->money($loan->getTotalInterest()),
                'totalCost' => $this->money($loan->getTotalCost()),
                'outstandingPrincipal' => $this->money($loan->getOutstandingPrincipal()),
                'outstandingInterest' => $this->money($loan->getOutstandingInterest()),
                'outstandingFees' => $this->money($loan->getOutstandingFees()),
                'disbursedAt' => $loan->getDisbursedAt()->format(DATE_ATOM),
                'nextDueDate' => $loan->getNextDueDate()?->format('Y-m-d') ?? '',
                'closedAt' => $loan->getClosedAt()?->format(DATE_ATOM) ?? '',
                'customerName' => $customer instanceof Customer
                    ? trim($customer->getFirstName().' '.$customer->getLastName())
                    : '',
                'customerNationalId' => $customer?->getNationalId() ?? '',
                'loanOfferName' => $offer?->getName() ?? '',
                'applicationReference' => $application?->getReference() ?? '',
                'disbursedByName' => $disbursedBy?->getFullName() ?? '',
            ];
        }, $this->loans->findForReport($status));

        return [
            'title' => 'Loans report',
            'columns' => self::LOAN_COLUMNS,
            'pdfColumns' => $this->pickColumns(self::LOAN_COLUMNS, [
                'reference',
                'customerName',
                'status',
                'currency',
                'principalAmount',
                'outstandingPrincipal',
                'annualInterestRate',
                'termMonths',
                'monthlyPayment',
                'disbursedAt',
            ]),
            'rows' => $rows,
            'filters' => [[
                'label' => 'Status',
                'value' => null === $status || '' === $status ? 'All statuses' : $this->humanize($status),
            ]],
        ];
    }

    /**
     * @return array{
     *     title: string,
     *     columns: list<array{key: string, label: string}>,
     *     pdfColumns: list<array{key: string, label: string}>,
     *     rows: list<array<string, scalar|null>>,
     *     filters: list<array{label: string, value: string}>
     * }
     */
    public function repayments(?\DateTimeImmutable $from = null, ?\DateTimeImmutable $to = null): array
    {
        $rows = array_map(function (\App\Entity\Repayment $repayment): array {
            $loan = $repayment->getLoan();
            $customer = $loan?->getCustomer();
            $recordedBy = $repayment->getRecordedBy();

            return [
                'reference' => $repayment->getReference(),
                'paymentDate' => $repayment->getPaymentDate()->format('Y-m-d'),
                'amount' => $this->money($repayment->getAmount()),
                'principalAllocated' => $this->money($repayment->getPrincipalAllocated()),
                'interestAllocated' => $this->money($repayment->getInterestAllocated()),
                'feeAllocated' => $this->money($repayment->getFeeAllocated()),
                'unallocatedAmount' => $this->money($repayment->getUnallocatedAmount()),
                'method' => $repayment->getMethod(),
                'loanReference' => $loan?->getReference() ?? '',
                'loanCurrency' => $loan?->getCurrency() ?? '',
                'customerName' => $customer instanceof Customer
                    ? trim($customer->getFirstName().' '.$customer->getLastName())
                    : '',
                'customerNationalId' => $customer?->getNationalId() ?? '',
                'recordedByName' => $recordedBy?->getFullName() ?? '',
                'note' => $repayment->getNote() ?? '',
                'createdAt' => $repayment->getCreatedAt()->format(DATE_ATOM),
            ];
        }, $this->repayments->findForReport($from, $to));

        return [
            'title' => 'Repayments report',
            'columns' => self::REPAYMENT_COLUMNS,
            'pdfColumns' => $this->pickColumns(self::REPAYMENT_COLUMNS, [
                'reference',
                'paymentDate',
                'loanReference',
                'customerName',
                'amount',
                'principalAllocated',
                'interestAllocated',
                'feeAllocated',
                'method',
            ]),
            'rows' => $rows,
            'filters' => [
                ['label' => 'From date', 'value' => $from?->format('Y-m-d') ?? 'Any'],
                ['label' => 'To date', 'value' => $to?->format('Y-m-d') ?? 'Any'],
            ],
        ];
    }

    /**
     * @param list<array{key: string, label: string}> $columns
     * @param list<string> $keys
     *
     * @return list<array{key: string, label: string}>
     */
    private function pickColumns(array $columns, array $keys): array
    {
        $byKey = [];
        foreach ($columns as $column) {
            $byKey[$column['key']] = $column;
        }
        $picked = [];
        foreach ($keys as $key) {
            if (isset($byKey[$key])) {
                $picked[] = $byKey[$key];
            }
        }

        return $picked;
    }

    private function humanize(string $value): string
    {
        return ucwords(strtolower(str_replace('_', ' ', $value)));
    }

    private function money(string $amount): string
    {
        return bcadd('' === $amount ? '0' : $amount, '0', 2);
    }
}
