<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\ApplicationComment;
use App\Entity\AppUser;
use App\Entity\Collateral;
use App\Entity\Customer;
use App\Entity\LoanApplication;
use App\Entity\LoanOffer;
use App\Repository\CollateralRepository;
use App\Repository\CustomerRepository;
use App\Repository\LoanApplicationRepository;
use App\Repository\LoanOfferRepository;
use App\Security\Voter\LoanApplicationVoter;
use App\Service\Loan\EligibilityService;
use App\Service\Loan\Exception\WorkflowException;
use App\Service\Loan\LoanApplicationWorkflow;
use App\Service\Loan\LoanCalculator;
use App\Service\Loan\LoanDisbursementService;
use App\Service\Loan\LoanSerializer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/loan-applications')]
final class LoanApplicationController extends AbstractController
{
    private const MAX_MONEY = '999999999999.99';

    public function __construct(
        private readonly LoanApplicationRepository $applications,
        private readonly CustomerRepository $customers,
        private readonly LoanOfferRepository $offers,
        private readonly CollateralRepository $collaterals,
        private readonly LoanApplicationWorkflow $workflow,
        private readonly LoanCalculator $calculator,
        private readonly EligibilityService $eligibility,
        private readonly LoanDisbursementService $disbursements,
        private readonly LoanSerializer $loanSerializer,
    ) {
    }

    #[Route('', name: 'api_loan_applications_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::VIEW);

        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 20)));
        $q = $request->query->get('q');
        $status = $request->query->get('status');
        $customerId = $request->query->get('customerId');
        $offerId = $request->query->get('offerId');

        $errors = [];
        if (is_string($status) && $status !== '' && !in_array($status, LoanApplication::STATUSES, true)) {
            $errors['status'][] = 'Invalid status filter.';
        }
        foreach (['customerId' => $customerId, 'offerId' => $offerId] as $field => $value) {
            if (is_string($value) && $value !== '' && !$this->isCanonicalUuid($value)) {
                $errors[$field][] = sprintf('%s must be a valid UUID.', $field);
            }
        }
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $result = $this->applications->search(
            is_string($q) ? $q : null,
            is_string($status) ? $status : null,
            is_string($customerId) ? $customerId : null,
            is_string($offerId) ? $offerId : null,
            $page,
            $limit,
        );

        return new JsonResponse([
            'items' => array_map(fn (LoanApplication $a) => $this->serialize($a), $result['items']),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $result['total'],
                'pages' => (int) ceil(max(1, $result['total']) / $limit),
            ],
        ]);
    }

    #[Route('/{id}', name: 'api_loan_applications_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::VIEW);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }

        return new JsonResponse(['loanApplication' => $this->serializeDetail($application)]);
    }

    #[Route('', name: 'api_loan_applications_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::CREATE);
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $p = $this->payload($request);
        $errors = [];
        foreach (['customerId', 'loanOfferId', 'requestedAmount', 'requestedTermMonths', 'purpose'] as $field) {
            if (!array_key_exists($field, $p) || $p[$field] === null || $p[$field] === '') {
                $errors[$field][] = sprintf('%s is required.', $field);
            }
        }

        $customer = null;
        if (isset($p['customerId']) && $p['customerId'] !== '') {
            $customer = $this->resolveCustomer($p['customerId'], $errors);
        }
        $offer = null;
        if (isset($p['loanOfferId']) && $p['loanOfferId'] !== '') {
            $offer = $this->resolveActiveOffer($p['loanOfferId'], $errors);
        }

        $amount = null;
        if (isset($p['requestedAmount']) && $p['requestedAmount'] !== '') {
            $amount = $this->decimalString($p['requestedAmount']);
            if ($amount === null) {
                $errors['requestedAmount'][] = 'Amount must be a valid number with at most 2 decimals.';
            } elseif (bccomp($amount, '0', 2) <= 0) {
                $errors['requestedAmount'][] = 'Amount must be greater than zero.';
                $amount = null;
            } elseif (bccomp($amount, self::MAX_MONEY, 2) > 0) {
                $errors['requestedAmount'][] = 'Amount is too large.';
                $amount = null;
            }
        }

        $term = null;
        if (isset($p['requestedTermMonths']) && $p['requestedTermMonths'] !== '') {
            $term = $this->parseTerm($p['requestedTermMonths']);
            if ($term === null) {
                $errors['requestedTermMonths'][] = 'Term must be a whole number of months between 1 and 600.';
            }
        }

        $purpose = null;
        if (isset($p['purpose']) && $p['purpose'] !== '') {
            $purpose = $this->purposeString($p['purpose'], $errors);
        }

        $currency = $this->normalizeCurrency($p['currency'] ?? null, $errors);

        if ($offer instanceof LoanOffer && $amount !== null && $term !== null) {
            $errors += $this->rangeErrors($amount, $term, $offer);
        }
        if ($errors !== []) {
            return $this->validationError($errors);
        }
        if (!$customer instanceof Customer || !$offer instanceof LoanOffer || $amount === null || $term === null || $purpose === null || $currency === null) {
            return $this->error('Unable to create application.', 422);
        }

        $application = $this->workflow->createDraft($customer, $offer, $user, $amount, $term, $purpose, $currency);

        return new JsonResponse(['loanApplication' => $this->serializeDetail($application)], 201);
    }

    #[Route('/{id}', name: 'api_loan_applications_update', methods: ['PUT', 'PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::CREATE);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }
        if ($application->getStatus() !== LoanApplication::STATUS_DRAFT) {
            return $this->error('Only draft applications can be modified.', 409);
        }

        $p = $this->payload($request);
        $errors = [];

        $offer = $application->getLoanOffer();
        if (array_key_exists('loanOfferId', $p)) {
            $offer = $this->resolveActiveOffer($p['loanOfferId'], $errors);
        }
        if (array_key_exists('customerId', $p)) {
            $customer = $this->resolveCustomer($p['customerId'], $errors);
            $currentCustomer = $application->getCustomer();
            if ($customer instanceof Customer && $currentCustomer instanceof Customer
                && (string) $customer->getId() !== (string) $currentCustomer->getId()) {
                $errors['customerId'][] = 'Customer cannot be changed on an existing application.';
            }
        }

        $amount = $application->getRequestedAmount();
        if (array_key_exists('requestedAmount', $p)) {
            $parsedAmount = $this->decimalString($p['requestedAmount']);
            if ($parsedAmount === null) {
                $errors['requestedAmount'][] = 'Amount must be a valid number with at most 2 decimals.';
            } elseif (bccomp($parsedAmount, '0', 2) <= 0) {
                $errors['requestedAmount'][] = 'Amount must be greater than zero.';
            } elseif (bccomp($parsedAmount, self::MAX_MONEY, 2) > 0) {
                $errors['requestedAmount'][] = 'Amount is too large.';
            } else {
                $amount = $parsedAmount;
            }
        }

        $term = $application->getRequestedTermMonths();
        if (array_key_exists('requestedTermMonths', $p)) {
            $parsedTerm = $this->parseTerm($p['requestedTermMonths']);
            if ($parsedTerm === null) {
                $errors['requestedTermMonths'][] = 'Term must be a whole number of months between 1 and 600.';
            } else {
                $term = $parsedTerm;
            }
        }

        $purpose = $application->getPurpose();
        if (array_key_exists('purpose', $p)) {
            $parsedPurpose = $this->purposeString($p['purpose'], $errors);
            if ($parsedPurpose !== null) {
                $purpose = $parsedPurpose;
            }
        }

        $currency = $application->getCurrency();
        if (array_key_exists('currency', $p)) {
            $parsedCurrency = $this->normalizeCurrency($p['currency'], $errors);
            if ($parsedCurrency !== null) {
                $currency = $parsedCurrency;
            }
        }

        if ($errors === [] && $offer instanceof LoanOffer) {
            $errors += $this->rangeErrors($amount, $term, $offer);
        }
        if ($errors !== []) {
            return $this->validationError($errors);
        }
        if (!$offer instanceof LoanOffer) {
            return $this->error('Loan offer not found.', 422);
        }

        $this->workflow->updateDraft($application, $offer, $amount, $term, $purpose, $currency);

        return new JsonResponse(['loanApplication' => $this->serializeDetail($application)]);
    }

    #[Route('/{id}', name: 'api_loan_applications_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::CREATE);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }

        try {
            $this->workflow->deleteDraft($application);
        } catch (WorkflowException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return new JsonResponse(null, 204);
    }

    #[Route('/{id}/submit', name: 'api_loan_applications_submit', methods: ['POST'])]
    public function submit(string $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::CREATE);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }

        return $this->runAction($application, fn () => $this->workflow->submit($application));
    }

    #[Route('/{id}/review', name: 'api_loan_applications_review', methods: ['POST'])]
    public function startReview(string $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::REVIEW);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return $this->runAction($application, fn () => $this->workflow->startReview($application, $user));
    }

    #[Route('/{id}/recommendation', name: 'api_loan_applications_recommendation', methods: ['POST'])]
    public function recommend(string $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::REVIEW);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $p = $this->payload($request);
        $errors = [];

        $recommendation = $p['recommendation'] ?? null;
        if (!is_string($recommendation) || !in_array($recommendation, LoanApplication::RECOMMENDATIONS, true)) {
            $errors['recommendation'][] = 'Recommendation must be APPROVE or REJECT.';
        }

        $score = null;
        if (array_key_exists('score', $p) && $p['score'] !== null && $p['score'] !== '') {
            $score = $this->parseInt($p['score']);
            if ($score === null || $score < 0 || $score > 100) {
                $errors['score'][] = 'Score must be a whole number between 0 and 100.';
            }
        }

        $note = null;
        if (array_key_exists('note', $p) && $p['note'] !== null) {
            if (!is_string($p['note'])) {
                $errors['note'][] = 'Note must be text.';
            } else {
                $note = trim($p['note']);
            }
        }

        if ($errors !== []) {
            return $this->validationError($errors);
        }

        return $this->runAction(
            $application,
            fn () => $this->workflow->recommend($application, $user, (string) $recommendation, $score, $note),
        );
    }

    #[Route('/{id}/approve', name: 'api_loan_applications_approve', methods: ['POST'])]
    public function approve(string $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::APPROVE);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $p = $this->payload($request);
        $comment = null;
        if (array_key_exists('comment', $p) && $p['comment'] !== null) {
            if (!is_string($p['comment'])) {
                return $this->validationError(['comment' => ['Comment must be text.']]);
            }
            $comment = trim($p['comment']);
        }

        return $this->runAction($application, fn () => $this->workflow->approve($application, $user, $comment));
    }

    #[Route('/{id}/reject', name: 'api_loan_applications_reject', methods: ['POST'])]
    public function reject(string $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::APPROVE);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $p = $this->payload($request);
        $reason = is_string($p['reason'] ?? null) ? trim($p['reason']) : '';
        if ($reason === '') {
            return $this->validationError(['reason' => ['Rejection reason is required.']]);
        }

        return $this->runAction($application, fn () => $this->workflow->reject($application, $user, $reason));
    }

    #[Route('/{id}/disburse', name: 'api_loan_applications_disburse', methods: ['POST'])]
    public function disburse(string $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::APPROVE);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        try {
            $loan = $this->disbursements->disburse($application, $user);
        } catch (WorkflowException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return new JsonResponse([
            'loanApplication' => $this->serializeDetail($application),
            'loan' => $this->loanSerializer->detail($loan),
        ], 201);
    }

    #[Route('/{id}/comments', name: 'api_loan_applications_comment', methods: ['POST'])]
    public function comment(string $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::COMMENT);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }
        $user = $this->currentUser();
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $p = $this->payload($request);
        $body = is_string($p['body'] ?? null) ? trim($p['body']) : '';
        if ($body === '') {
            return $this->validationError(['body' => ['Comment body is required.']]);
        }

        $comment = $this->workflow->addComment($application, $user, $body);

        return new JsonResponse([
            'comment' => $this->serializeComment($comment),
            'loanApplication' => $this->serializeDetail($application),
        ], 201);
    }

    #[Route('/{id}/collaterals', name: 'api_loan_applications_collateral_create', methods: ['POST'])]
    public function addCollateral(string $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::COLLATERAL);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }

        [$errors, $data] = $this->normalizeCollateral($this->payload($request), true);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        try {
            $collateral = $this->workflow->addCollateral($application, $data);
        } catch (WorkflowException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return new JsonResponse([
            'collateral' => $this->serializeCollateral($collateral),
            'loanApplication' => $this->serializeDetail($application),
        ], 201);
    }

    #[Route('/{id}/collaterals/{collateralId}', name: 'api_loan_applications_collateral_update', methods: ['PUT', 'PATCH'])]
    public function updateCollateral(string $id, string $collateralId, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::COLLATERAL);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }
        $collateral = $this->findCollateralOr404($application, $collateralId);
        if ($collateral instanceof JsonResponse) {
            return $collateral;
        }

        [$errors, $data] = $this->normalizeCollateral($this->payload($request), false);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        try {
            $this->workflow->updateCollateral($collateral, $data);
        } catch (WorkflowException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return new JsonResponse(['loanApplication' => $this->serializeDetail($application)]);
    }

    #[Route('/{id}/collaterals/{collateralId}', name: 'api_loan_applications_collateral_delete', methods: ['DELETE'])]
    public function deleteCollateral(string $id, string $collateralId): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanApplicationVoter::COLLATERAL);

        $application = $this->findOr404($id);
        if ($application instanceof JsonResponse) {
            return $application;
        }
        $collateral = $this->findCollateralOr404($application, $collateralId);
        if ($collateral instanceof JsonResponse) {
            return $collateral;
        }

        try {
            $this->workflow->removeCollateral($collateral);
        } catch (WorkflowException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return new JsonResponse(null, 204);
    }

    private function findOr404(string $id): LoanApplication|JsonResponse
    {
        if (!$this->isCanonicalUuid($id)) {
            return $this->error('Application not found.', 404);
        }
        $application = $this->applications->find($id);
        if (!$application instanceof LoanApplication) {
            return $this->error('Application not found.', 404);
        }

        return $application;
    }

    private function findCollateralOr404(LoanApplication $application, string $collateralId): Collateral|JsonResponse
    {
        if (!$this->isCanonicalUuid($collateralId)) {
            return $this->error('Collateral not found.', 404);
        }
        $collateral = $this->collaterals->findOneBy(['id' => $collateralId, 'application' => $application]);
        if (!$collateral instanceof Collateral) {
            return $this->error('Collateral not found.', 404);
        }

        return $collateral;
    }

    private function currentUser(): AppUser|JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        return $user;
    }

    private function runAction(LoanApplication $application, callable $action): JsonResponse
    {
        try {
            $action();
        } catch (WorkflowException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return new JsonResponse(['loanApplication' => $this->serializeDetail($application)]);
    }

    /**
     * @param array<string, string[]> $errors
     */
    private function resolveCustomer(mixed $value, array &$errors): ?Customer
    {
        if (!is_string($value) || !$this->isCanonicalUuid($value)) {
            $errors['customerId'][] = 'customerId must be a valid UUID.';

            return null;
        }
        $customer = $this->customers->find($value);
        if (!$customer instanceof Customer) {
            $errors['customerId'][] = 'Customer not found.';

            return null;
        }

        return $customer;
    }

    /**
     * @param array<string, string[]> $errors
     */
    private function resolveActiveOffer(mixed $value, array &$errors): ?LoanOffer
    {
        if (!is_string($value) || !$this->isCanonicalUuid($value)) {
            $errors['loanOfferId'][] = 'loanOfferId must be a valid UUID.';

            return null;
        }
        $offer = $this->offers->find($value);
        if (!$offer instanceof LoanOffer) {
            $errors['loanOfferId'][] = 'Loan offer not found.';

            return null;
        }
        if (!$offer->isActive()) {
            $errors['loanOfferId'][] = 'The loan offer is not active.';

            return null;
        }

        return $offer;
    }

    /**
     * @param array<string, string[]> $errors
     */
    private function purposeString(mixed $value, array &$errors): ?string
    {
        if (!is_string($value)) {
            $errors['purpose'][] = 'Purpose must be text.';

            return null;
        }
        $purpose = trim($value);
        if ($purpose === '') {
            $errors['purpose'][] = 'Purpose is required.';

            return null;
        }
        if (mb_strlen($purpose) > 255) {
            $errors['purpose'][] = 'Purpose must be at most 255 characters.';

            return null;
        }

        return $purpose;
    }

    /**
     * @return array<string, string[]>
     */
    private function rangeErrors(string $amount, int $term, LoanOffer $offer): array
    {
        $errors = [];
        if (bccomp($amount, $offer->getMinAmount(), 2) < 0 || bccomp($amount, $offer->getMaxAmount(), 2) > 0) {
            $errors['requestedAmount'][] = sprintf(
                'Requested amount must be between %s and %s for this loan offer.',
                $offer->getMinAmount(),
                $offer->getMaxAmount(),
            );
        }
        if ($term < $offer->getMinTermMonths() || $term > $offer->getMaxTermMonths()) {
            $errors['requestedTermMonths'][] = sprintf(
                'Requested term must be between %d and %d months for this loan offer.',
                $offer->getMinTermMonths(),
                $offer->getMaxTermMonths(),
            );
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $p
     * @return array{0: array<string, string[]>, 1: array<string, mixed>}
     */
    private function normalizeCurrency(mixed $value, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            return 'MAD';
        }
        if (!is_string($value) || !preg_match('/^[A-Za-z]{3}$/', trim($value))) {
            $errors['currency'][] = 'Currency must be a 3-letter code.';

            return null;
        }

        return strtoupper(trim($value));
    }

    private function normalizeCollateral(array $p, bool $isCreate): array
    {
        $errors = [];
        $data = [];

        if ($isCreate || array_key_exists('type', $p)) {
            $type = $p['type'] ?? null;
            if (!is_string($type) || !in_array($type, Collateral::TYPES, true)) {
                $errors['type'][] = 'Type must be one of: '.implode(', ', Collateral::TYPES).'.';
            } else {
                $data['type'] = $type;
            }
        }
        if ($isCreate || array_key_exists('description', $p)) {
            $description = is_string($p['description'] ?? null) ? trim($p['description']) : '';
            if ($description === '') {
                $errors['description'][] = 'Description is required.';
            } elseif (mb_strlen($description) > 255) {
                $errors['description'][] = 'Description must be at most 255 characters.';
            } else {
                $data['description'] = $description;
            }
        }
        if ($isCreate || array_key_exists('estimatedValue', $p)) {
            $value = $this->decimalString($p['estimatedValue'] ?? null);
            if ($value === null) {
                $errors['estimatedValue'][] = 'Estimated value must be a valid number with at most 2 decimals.';
            } elseif (bccomp($value, '0', 2) < 0) {
                $errors['estimatedValue'][] = 'Estimated value cannot be negative.';
            } elseif (bccomp($value, self::MAX_MONEY, 2) > 0) {
                $errors['estimatedValue'][] = 'Estimated value is too large.';
            } else {
                $data['estimatedValue'] = $value;
            }
        }
        if ($isCreate || array_key_exists('currency', $p)) {
            $currency = $p['currency'] ?? null;
            if ($currency === null || $currency === '') {
                $data['currency'] = 'MAD';
            } elseif (!is_string($currency) || !preg_match('/^[A-Za-z]{3}$/', trim($currency))) {
                $errors['currency'][] = 'Currency must be a 3-letter code.';
            } else {
                $data['currency'] = strtoupper(trim($currency));
            }
        }
        if ($isCreate || array_key_exists('status', $p)) {
            $status = $p['status'] ?? null;
            if ($status === null || $status === '') {
                $data['status'] = Collateral::STATUS_PLEDGED;
            } elseif (!is_string($status) || !in_array($status, Collateral::STATUSES, true)) {
                $errors['status'][] = 'Status must be one of: '.implode(', ', Collateral::STATUSES).'.';
            } else {
                $data['status'] = $status;
            }
        }
        if ($isCreate || array_key_exists('pledgedAt', $p)) {
            $raw = $p['pledgedAt'] ?? null;
            if ($raw === null || $raw === '') {
                $data['pledgedAt'] = new \DateTimeImmutable('today');
            } elseif (!is_string($raw)) {
                $errors['pledgedAt'][] = 'Pledged date must be in YYYY-MM-DD format.';
            } else {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
                if (!$date instanceof \DateTimeImmutable || $date->format('Y-m-d') !== $raw) {
                    $errors['pledgedAt'][] = 'Pledged date must be in YYYY-MM-DD format.';
                } else {
                    $data['pledgedAt'] = $date;
                }
            }
        }

        return [$errors, $data];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(LoanApplication $a): array
    {
        return [
            'id' => (string) $a->getId(),
            'reference' => $a->getReference(),
            'status' => $a->getStatus(),
            'customer' => $a->getCustomer() instanceof Customer ? $this->customerSummary($a->getCustomer()) : null,
            'loanOffer' => $a->getLoanOffer() instanceof LoanOffer ? $this->offerSummary($a->getLoanOffer()) : null,
            'requestedAmount' => $this->money($a->getRequestedAmount()),
            'currency' => $a->getCurrency(),
            'requestedTermMonths' => $a->getRequestedTermMonths(),
            'purpose' => $a->getPurpose(),
            'monthlyIncomeSnapshot' => $this->money($a->getMonthlyIncomeSnapshot()),
            'monthlyDebtsSnapshot' => $this->money($a->getMonthlyDebtsSnapshot()),
            'creditScoreSnapshot' => $a->getCreditScoreSnapshot(),
            'analystRecommendation' => $a->getAnalystRecommendation(),
            'analystScore' => $a->getAnalystScore(),
            'decisionComment' => $a->getDecisionComment(),
            'submittedBy' => $this->userSummary($a->getSubmittedBy()),
            'reviewedBy' => $this->userSummary($a->getReviewedBy()),
            'decidedBy' => $this->userSummary($a->getDecidedBy()),
            'submittedAt' => $a->getSubmittedAt()?->format(DATE_ATOM),
            'reviewedAt' => $a->getReviewedAt()?->format(DATE_ATOM),
            'decidedAt' => $a->getDecidedAt()?->format(DATE_ATOM),
            'createdAt' => $a->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $a->getUpdatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDetail(LoanApplication $a): array
    {
        $data = $this->serialize($a);
        $customer = $a->getCustomer();
        $offer = $a->getLoanOffer();

        $calculation = null;
        $eligibility = null;
        if ($customer instanceof Customer && $offer instanceof LoanOffer
            && bccomp($a->getRequestedAmount(), '0', 2) > 0 && $a->getRequestedTermMonths() > 0) {
            $calculation = $this->calculator->calculate($offer, $a->getRequestedAmount(), $a->getRequestedTermMonths());
            $eligibility = $this->eligibility->evaluate(
                $customer,
                $offer,
                $a->getRequestedAmount(),
                $a->getRequestedTermMonths(),
                $calculation['monthlyPayment'],
            );
        }

        $data['calculation'] = $calculation;
        $data['eligibility'] = $eligibility;
        $data['customerDetails'] = $customer instanceof Customer ? [
            'nationalId' => $customer->getNationalId(),
            'country' => $customer->getCountry(),
            'email' => $customer->getEmail(),
            'phone' => $customer->getPhone(),
            'employmentStatus' => $customer->getEmploymentStatus(),
            'status' => $customer->getStatus(),
            'monthlyIncome' => $this->money($customer->getMonthlyIncome()),
            'monthlyDebts' => $this->money($customer->getMonthlyDebts()),
            'creditScore' => $customer->getCreditScore(),
        ] : null;
        $data['comments'] = array_values(array_map(
            fn (ApplicationComment $c) => $this->serializeComment($c),
            $a->getComments()->toArray(),
        ));
        $data['collaterals'] = array_values(array_map(
            fn (Collateral $c) => $this->serializeCollateral($c),
            $a->getCollaterals()->toArray(),
        ));
        $data['permissions'] = $this->permissions($a);
        $data['loan'] = $a->getLoan() !== null ? $this->loanSerializer->summary($a->getLoan()) : null;

        return $data;
    }

    /**
     * @return array<string, bool>
     */
    private function permissions(LoanApplication $a): array
    {
        $status = $a->getStatus();
        $canCreate = $this->isGranted(LoanApplicationVoter::CREATE, $a);
        $canReview = $this->isGranted(LoanApplicationVoter::REVIEW, $a);
        $canDecide = $this->isGranted(LoanApplicationVoter::APPROVE, $a);

        return [
            'canEdit' => $canCreate && $status === LoanApplication::STATUS_DRAFT,
            'canDelete' => $canCreate && $status === LoanApplication::STATUS_DRAFT,
            'canSubmit' => $canCreate && $status === LoanApplication::STATUS_DRAFT,
            'canReview' => $canReview && $status === LoanApplication::STATUS_SUBMITTED,
            'canRecommend' => $canReview && $status === LoanApplication::STATUS_UNDER_REVIEW,
            'canApprove' => $canDecide && $status === LoanApplication::STATUS_UNDER_REVIEW,
            'canReject' => $canDecide && in_array($status, [
                LoanApplication::STATUS_SUBMITTED,
                LoanApplication::STATUS_UNDER_REVIEW,
            ], true),
            'canDisburse' => $canDecide && $status === LoanApplication::STATUS_APPROVED
                && $a->getLoan() === null,
            'canComment' => $this->isGranted(LoanApplicationVoter::COMMENT, $a),
            'canManageCollateral' => $this->isGranted(LoanApplicationVoter::COLLATERAL, $a) && in_array($status, [
                LoanApplication::STATUS_DRAFT,
                LoanApplication::STATUS_SUBMITTED,
                LoanApplication::STATUS_UNDER_REVIEW,
            ], true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function customerSummary(Customer $c): array
    {
        return [
            'id' => (string) $c->getId(),
            'firstName' => $c->getFirstName(),
            'lastName' => $c->getLastName(),
            'fullName' => trim($c->getFirstName().' '.$c->getLastName()),
            'nationalId' => $c->getNationalId(),
            'country' => $c->getCountry(),
            'status' => $c->getStatus(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function offerSummary(LoanOffer $o): array
    {
        return [
            'id' => (string) $o->getId(),
            'name' => $o->getName(),
            'type' => $o->getType(),
            'currency' => $o->getCurrency(),
            'annualInterestRate' => $o->getAnnualInterestRate(),
            'minAmount' => $o->getMinAmount(),
            'maxAmount' => $o->getMaxAmount(),
            'minTermMonths' => $o->getMinTermMonths(),
            'maxTermMonths' => $o->getMaxTermMonths(),
            'collateralRequired' => $o->isCollateralRequired(),
            'isActive' => $o->isActive(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function userSummary(?AppUser $user): ?array
    {
        if (!$user instanceof AppUser) {
            return null;
        }

        return [
            'id' => (string) $user->getId(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'fullName' => trim($user->getFirstName().' '.$user->getLastName()),
            'email' => $user->getEmail(),
            'role' => $user->getRole(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeComment(ApplicationComment $c): array
    {
        return [
            'id' => (string) $c->getId(),
            'author' => $this->userSummary($c->getAuthor()),
            'body' => $c->getBody(),
            'type' => $c->getType(),
            'createdAt' => $c->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeCollateral(Collateral $c): array
    {
        return [
            'id' => (string) $c->getId(),
            'type' => $c->getType(),
            'description' => $c->getDescription(),
            'estimatedValue' => $this->money($c->getEstimatedValue()),
            'currency' => $c->getCurrency(),
            'status' => $c->getStatus(),
            'pledgedAt' => $c->getPledgedAt()->format('Y-m-d'),
            'releasedAt' => $c->getReleasedAt()?->format('Y-m-d'),
            'createdAt' => $c->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $c->getUpdatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * Normalises DECIMAL columns to two decimal places across database drivers.
     */
    private function money(string $value): string
    {
        return bcadd($value, '0', 2);
    }

    private function isCanonicalUuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    private function decimalString(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return number_format((float) $value, 2, '.', '');
        }
        if (is_string($value) && preg_match('/^\d+(\.\d{1,2})?$/', trim($value))) {
            return number_format((float) $value, 2, '.', '');
        }

        return null;
    }

    private function parseInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
            return (int) trim($value);
        }

        return null;
    }

    private function parseTerm(mixed $value): ?int
    {
        $term = $this->parseInt($value);
        if ($term === null || $term < 1 || $term > 600) {
            return null;
        }

        return $term;
    }

    /**
     * @return array<string, mixed>
     */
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

    /**
     * @param array<string, string[]> $errors
     */
    private function validationError(array $errors): JsonResponse
    {
        return new JsonResponse(['message' => 'Validation failed.', 'errors' => $errors], 422);
    }

    /**
     * @param array<string, string[]> $errors
     */
    private function error(string $message, int $status, array $errors = []): JsonResponse
    {
        return new JsonResponse(['message' => $message, 'errors' => $errors !== [] ? $errors : new \stdClass()], $status);
    }
}
