<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Entity\LoanOffer;
use App\Repository\LoanOfferRepository;
use App\Service\Export\CsvExporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/admin')]
#[IsGranted(AppUser::ROLE_ADMIN)]
final class AdminDataController extends AbstractController
{
    /** @var list<array{key: string, label: string}> */
    private const OFFER_COLUMNS = [
        ['key' => 'id', 'label' => 'ID'],
        ['key' => 'name', 'label' => 'Name'],
        ['key' => 'slug', 'label' => 'Slug'],
        ['key' => 'type', 'label' => 'Type'],
        ['key' => 'currency', 'label' => 'Currency'],
        ['key' => 'annualInterestRate', 'label' => 'Annual interest rate (%)'],
        ['key' => 'minAmount', 'label' => 'Minimum amount'],
        ['key' => 'maxAmount', 'label' => 'Maximum amount'],
        ['key' => 'minTermMonths', 'label' => 'Minimum term (months)'],
        ['key' => 'maxTermMonths', 'label' => 'Maximum term (months)'],
        ['key' => 'processingFeeRate', 'label' => 'Processing fee rate (%)'],
        ['key' => 'processingFeeFixed', 'label' => 'Processing fee (fixed)'],
        ['key' => 'minMonthlyIncome', 'label' => 'Minimum monthly income'],
        ['key' => 'maxDebtToIncomeRatio', 'label' => 'Maximum debt-to-income ratio (%)'],
        ['key' => 'minCreditScore', 'label' => 'Minimum credit score'],
        ['key' => 'minAge', 'label' => 'Minimum age'],
        ['key' => 'employmentRequired', 'label' => 'Employment required'],
        ['key' => 'collateralRequired', 'label' => 'Collateral required'],
        ['key' => 'isActive', 'label' => 'Active'],
        ['key' => 'createdAt', 'label' => 'Created at'],
        ['key' => 'updatedAt', 'label' => 'Updated at'],
    ];

    public function __construct(
        private readonly LoanOfferRepository $offers,
        private readonly CsvExporter $csvExporter,
    ) {
    }

    #[Route('/loan-offers/export', name: 'api_admin_loan_offers_export', methods: ['GET'])]
    public function exportLoanOffers(Request $request): Response
    {
        $errors = [];
        $q = $this->stringQuery($request, 'q');
        $type = $this->stringQuery($request, 'type');
        if ($type !== null && !in_array($type, LoanOffer::TYPES, true)) {
            $errors['type'][] = 'Invalid loan offer type.';
        }
        $activeRaw = $this->stringQuery($request, 'active');
        $active = null;
        if ($activeRaw !== null) {
            if (in_array($activeRaw, ['true', '1'], true)) {
                $active = true;
            } elseif (in_array($activeRaw, ['false', '0'], true)) {
                $active = false;
            } else {
                $errors['active'][] = 'Active filter must be true or false.';
            }
        }
        if ($errors !== []) {
            return new JsonResponse([
                'message' => 'Validation failed.',
                'errors' => $errors,
            ], 422);
        }

        $rows = array_map(function (LoanOffer $offer): array {
            return [
                'id' => (string) $offer->getId(),
                'name' => $offer->getName(),
                'slug' => $offer->getSlug(),
                'type' => $offer->getType(),
                'currency' => $offer->getCurrency(),
                'annualInterestRate' => $this->money($offer->getAnnualInterestRate()),
                'minAmount' => $this->money($offer->getMinAmount()),
                'maxAmount' => $this->money($offer->getMaxAmount()),
                'minTermMonths' => $offer->getMinTermMonths(),
                'maxTermMonths' => $offer->getMaxTermMonths(),
                'processingFeeRate' => $this->money($offer->getProcessingFeeRate()),
                'processingFeeFixed' => $this->money($offer->getProcessingFeeFixed()),
                'minMonthlyIncome' => $offer->getMinMonthlyIncome() !== null ? $this->money($offer->getMinMonthlyIncome()) : '',
                'maxDebtToIncomeRatio' => $offer->getMaxDebtToIncomeRatio() !== null ? $this->money($offer->getMaxDebtToIncomeRatio()) : '',
                'minCreditScore' => $offer->getMinCreditScore() ?? '',
                'minAge' => $offer->getMinAge() ?? '',
                'employmentRequired' => $offer->isEmploymentRequired() ? 'yes' : 'no',
                'collateralRequired' => $offer->isCollateralRequired() ? 'yes' : 'no',
                'isActive' => $offer->isActive() ? 'yes' : 'no',
                'createdAt' => $offer->getCreatedAt()->format(DATE_ATOM),
                'updatedAt' => $offer->getUpdatedAt()->format(DATE_ATOM),
            ];
        }, $this->offers->findForExport($q, $type, $active));

        $csv = $this->csvExporter->export(self::OFFER_COLUMNS, $rows);
        $filename = sprintf('loan-offers-export-%s.csv', (new \DateTimeImmutable())->format('Y-m-d-His'));

        return $this->downloadResponse($csv, 'text/csv; charset=UTF-8', $filename);
    }

    private function downloadResponse(string $content, string $contentType, string $filename): Response
    {
        return new Response($content, Response::HTTP_OK, [
            'Content-Type' => $contentType,
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
            'Content-Length' => (string) strlen($content),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function money(string $amount): string
    {
        return bcadd('' === $amount ? '0' : $amount, '0', 2);
    }

    private function stringQuery(Request $request, string $key): ?string
    {
        $value = $request->query->get($key);
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
