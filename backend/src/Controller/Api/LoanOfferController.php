<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\LoanOffer;
use App\Repository\LoanOfferRepository;
use App\Security\Voter\LoanOfferVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/loan-offers')]
final class LoanOfferController extends AbstractController
{
    public function __construct(
        private readonly LoanOfferRepository $offers,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'api_loan_offers_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanOfferVoter::VIEW);

        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 20)));
        $q = $request->query->get('q');
        $type = $request->query->get('type');
        $active = $request->query->get('active');
        $activeBool = null;
        if ($active === 'true' || $active === '1') {
            $activeBool = true;
        }
        if ($active === 'false' || $active === '0') {
            $activeBool = false;
        }

        $result = $this->offers->search(is_string($q) ? $q : null, is_string($type) ? $type : null, $activeBool, $page, $limit);

        return new JsonResponse([
            'items' => array_map(fn (LoanOffer $o) => $this->serialize($o), $result['items']),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $result['total'],
                'pages' => (int) ceil(max(1, $result['total']) / $limit),
            ],
        ]);
    }

    #[Route('/{id}', name: 'api_loan_offers_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $offer = $this->findOr404($id);
        if ($offer instanceof JsonResponse) {
            return $offer;
        }
        $this->denyAccessUnlessGranted(LoanOfferVoter::VIEW, $offer);

        return new JsonResponse(['loanOffer' => $this->serialize($offer)]);
    }

    #[Route('', name: 'api_loan_offers_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanOfferVoter::MANAGE);
        $offer = new LoanOffer();
        $errors = $this->apply($offer, $this->payload($request), true);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $this->em->persist($offer);
        $this->em->flush();

        return new JsonResponse(['loanOffer' => $this->serialize($offer)], 201);
    }

    #[Route('/{id}', name: 'api_loan_offers_update', methods: ['PUT', 'PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $offer = $this->findOr404($id);
        if ($offer instanceof JsonResponse) {
            return $offer;
        }
        $this->denyAccessUnlessGranted(LoanOfferVoter::MANAGE, $offer);

        $errors = $this->apply($offer, $this->payload($request), false);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $this->em->flush();
        return new JsonResponse(['loanOffer' => $this->serialize($offer)]);
    }

    #[Route('/{id}/deactivate', name: 'api_loan_offers_deactivate', methods: ['POST'])]
    public function deactivate(string $id): JsonResponse
    {
        $offer = $this->findOr404($id);
        if ($offer instanceof JsonResponse) {
            return $offer;
        }
        $this->denyAccessUnlessGranted(LoanOfferVoter::MANAGE, $offer);
        $offer->setIsActive(false);
        $this->em->flush();
        return new JsonResponse(['loanOffer' => $this->serialize($offer)]);
    }

    #[Route('/{id}/activate', name: 'api_loan_offers_activate', methods: ['POST'])]
    public function activate(string $id): JsonResponse
    {
        $offer = $this->findOr404($id);
        if ($offer instanceof JsonResponse) {
            return $offer;
        }
        $this->denyAccessUnlessGranted(LoanOfferVoter::MANAGE, $offer);
        $offer->setIsActive(true);
        $this->em->flush();
        return new JsonResponse(['loanOffer' => $this->serialize($offer)]);
    }

    private function findOr404(string $id): LoanOffer|JsonResponse
    {
        $offer = $this->offers->find($id);
        if (!$offer instanceof LoanOffer) {
            return $this->error('Loan offer not found.', 404);
        }
        return $offer;
    }

    /**
     * @param array<string,mixed> $p
     * @return array<string,string[]>
     */
    private function apply(LoanOffer $o, array $p, bool $isCreate): array
    {
        $errors = [];
        $has = static fn (string $k): bool => array_key_exists($k, $p);
        $str = static fn (mixed $v): ?string => is_string($v) ? $v : null;

        if ($isCreate || $has('name')) {
            $v = trim((string) $str($p['name'] ?? null));
            if ($v === '') {
                $errors['name'][] = 'Name is required.';
            } else {
                $o->setName($v);
            }
        }
        if ($isCreate || $has('slug')) {
            $v = trim(mb_strtolower((string) $str($p['slug'] ?? null)));
            if ($v === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $v)) {
                $errors['slug'][] = 'Slug must be lowercase letters, numbers, and hyphens.';
            } else {
                $o->setSlug($v);
            }
        }
        if ($isCreate || $has('type')) {
            $v = (string) $str($p['type'] ?? null);
            if (!in_array($v, LoanOffer::TYPES, true)) {
                $errors['type'][] = 'Invalid loan offer type.';
            } else {
                $o->setType($v);
            }
        }
        if ($isCreate || $has('currency')) {
            $raw = $p['currency'] ?? 'MAD';
            if ($isCreate && ($raw === null || $raw === '')) {
                $raw = 'MAD';
            }
            $v = is_string($raw) ? strtoupper(trim($raw)) : '';
            if (!preg_match('/^[A-Z]{3}$/', $v)) {
                $errors['currency'][] = 'Currency must be a 3-letter code.';
            } else {
                $o->setCurrency($v);
            }
        }
        if ($has('description')) {
            $v = $str($p['description'] ?? null);
            $o->setDescription($v);
        }

        $this->applyMoney($o, $p, $errors, 'annualInterestRate', true, $isCreate, false);
        $this->applyMoney($o, $p, $errors, 'minAmount', true, $isCreate, true);
        $this->applyMoney($o, $p, $errors, 'maxAmount', true, $isCreate, true);
        $this->applyMoney($o, $p, $errors, 'processingFeeRate', false, $isCreate, false, '0.00');
        $this->applyMoney($o, $p, $errors, 'processingFeeFixed', false, $isCreate, false, '0.00');
        $this->applyMoney($o, $p, $errors, 'minMonthlyIncome', false, $isCreate, false, null, true);
        $this->applyMoney($o, $p, $errors, 'maxDebtToIncomeRatio', false, $isCreate, false, null, true);

        foreach (['minTermMonths', 'maxTermMonths'] as $field) {
            if ($isCreate || $has($field)) {
                $raw = $p[$field] ?? null;
                if (is_int($raw) || (is_string($raw) && preg_match('/^\d+$/', $raw))) {
                    $val = (int) $raw;
                    if ($val < 1) {
                        $errors[$field][] = 'Must be at least 1.';
                    } else {
                        $o->{'set'.ucfirst($field)}($val);
                    }
                } else {
                    $errors[$field][] = 'Must be a positive integer.';
                }
            }
        }

        if ($has('minCreditScore') || $isCreate && array_key_exists('minCreditScore', $p)) {
            $raw = $p['minCreditScore'] ?? null;
            if ($raw === null || $raw === '') {
                $o->setMinCreditScore(null);
            } elseif (is_int($raw) || (is_string($raw) && preg_match('/^\d+$/', $raw))) {
                $val = (int) $raw;
                if ($val < 300 || $val > 850) {
                    $errors['minCreditScore'][] = 'Must be between 300 and 850.';
                } else {
                    $o->setMinCreditScore($val);
                }
            } else {
                $errors['minCreditScore'][] = 'Must be an integer.';
            }
        }
        if ($has('minAge') || $isCreate && array_key_exists('minAge', $p)) {
            $raw = $p['minAge'] ?? null;
            if ($raw === null || $raw === '') {
                $o->setMinAge(null);
            } elseif (is_int($raw) || (is_string($raw) && preg_match('/^\d+$/', $raw))) {
                $o->setMinAge((int) $raw);
            } else {
                $errors['minAge'][] = 'Must be an integer.';
            }
        }
        foreach (['employmentRequired', 'collateralRequired', 'isActive'] as $boolField) {
            if ($has($boolField)) {
                $raw = $p[$boolField];
                if (!is_bool($raw)) {
                    $errors[$boolField][] = 'Must be boolean.';
                } else {
                    $o->{'set'.ucfirst($boolField)}($raw);
                }
            }
        }

        // Cross-field rules
        if (bccomp($o->getMinAmount(), $o->getMaxAmount(), 2) === 1) {
            $errors['minAmount'][] = 'Minimum amount must be less than or equal to maximum amount.';
        }
        if ($o->getMinTermMonths() > $o->getMaxTermMonths()) {
            $errors['minTermMonths'][] = 'Minimum term must be less than or equal to maximum term.';
        }

        // uniqueness slug
        if ($o->getSlug() !== '') {
            $existing = $this->offers->findOneBy(['slug' => $o->getSlug()]);
            if ($existing && (string) $existing->getId() !== (string) $o->getId()) {
                $errors['slug'][] = 'This slug is already used.';
            }
        }

        return $errors;
    }

    /**
     * @param array<string,mixed> $p
     * @param array<string,string[]> $errors
     */
    private function applyMoney(LoanOffer $o, array $p, array &$errors, string $field, bool $required, bool $isCreate, bool $positive, ?string $default = null, bool $nullable = false): void
    {
        if (!$isCreate && !array_key_exists($field, $p)) {
            return;
        }
        $raw = $p[$field] ?? $default;
        if (($raw === null || $raw === '') && $nullable) {
            $o->{'set'.ucfirst($field)}(null);
            return;
        }
        if (($raw === null || $raw === '') && !$required) {
            $o->{'set'.ucfirst($field)}($default ?? '0.00');
            return;
        }
        $val = $this->decimalString($raw);
        if ($val === null) {
            $errors[$field][] = 'Must be a valid number.';
            return;
        }
        if ($positive && bccomp($val, '0', 2) <= 0) {
            $errors[$field][] = 'Must be greater than zero.';
            return;
        }
        if (!$positive && bccomp($val, '0', 2) < 0) {
            $errors[$field][] = 'Must be zero or greater.';
            return;
        }
        $o->{'set'.ucfirst($field)}($val);
    }

    private function decimalString(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return number_format((float) $value, 2, '.', '');
        }
        if (is_string($value) && preg_match('/^-?\d+(\.\d{1,2})?$/', trim($value))) {
            return number_format((float) $value, 2, '.', '');
        }
        return null;
    }

    /** @return array<string,mixed> */
    private function payload(Request $request): array
    {
        $content = $request->getContent();
        if (trim($content) === '') {
            return [];
        }
        try {
            $d = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }
        return is_array($d) ? $d : [];
    }

    /** @return array<string,mixed> */
    private function serialize(LoanOffer $o): array
    {
        return [
            'id' => (string) $o->getId(),
            'name' => $o->getName(),
            'slug' => $o->getSlug(),
            'type' => $o->getType(),
            'currency' => $o->getCurrency(),
            'description' => $o->getDescription(),
            'annualInterestRate' => $o->getAnnualInterestRate(),
            'minAmount' => $o->getMinAmount(),
            'maxAmount' => $o->getMaxAmount(),
            'minTermMonths' => $o->getMinTermMonths(),
            'maxTermMonths' => $o->getMaxTermMonths(),
            'processingFeeRate' => $o->getProcessingFeeRate(),
            'processingFeeFixed' => $o->getProcessingFeeFixed(),
            'minMonthlyIncome' => $o->getMinMonthlyIncome(),
            'maxDebtToIncomeRatio' => $o->getMaxDebtToIncomeRatio(),
            'minCreditScore' => $o->getMinCreditScore(),
            'minAge' => $o->getMinAge(),
            'employmentRequired' => $o->isEmploymentRequired(),
            'collateralRequired' => $o->isCollateralRequired(),
            'isActive' => $o->isActive(),
            'createdAt' => $o->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $o->getUpdatedAt()->format(DATE_ATOM),
        ];
    }

    /** @param array<string,string[]> $errors */
    private function validationError(array $errors): JsonResponse
    {
        return new JsonResponse(['message' => 'Validation failed.', 'errors' => $errors], 422);
    }

    /** @param array<string,string[]> $errors */
    private function error(string $message, int $status, array $errors = []): JsonResponse
    {
        return new JsonResponse(['message' => $message, 'errors' => $errors !== [] ? $errors : new \stdClass()], $status);
    }
}
