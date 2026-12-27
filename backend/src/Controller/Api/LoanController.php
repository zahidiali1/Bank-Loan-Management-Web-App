<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Entity\Loan;
use App\Entity\Repayment;
use App\Repository\LoanRepository;
use App\Repository\RepaymentRepository;
use App\Security\Voter\LoanVoter;
use App\Service\Loan\Exception\WorkflowException;
use App\Service\Loan\LoanSerializer;
use App\Service\Loan\RepaymentService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/loans')]
final class LoanController extends AbstractController
{
    private const MAX_MONEY = '999999999999.99';

    public function __construct(
        private readonly LoanRepository $loans,
        private readonly RepaymentRepository $repayments,
        private readonly RepaymentService $repaymentService,
        private readonly LoanSerializer $serializer,
    ) {
    }

    #[Route('', name: 'api_loans_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanVoter::VIEW);

        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 20)));
        $q = $request->query->get('q');
        $status = $request->query->get('status');
        $customerId = $request->query->get('customerId');

        $errors = [];
        if (is_string($status) && $status !== '' && !in_array($status, Loan::STATUSES, true)) {
            $errors['status'][] = 'Invalid status filter.';
        }
        if (is_string($customerId) && $customerId !== '' && !$this->isCanonicalUuid($customerId)) {
            $errors['customerId'][] = 'customerId must be a valid UUID.';
        }
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $result = $this->loans->search(
            is_string($q) ? $q : null,
            is_string($status) ? $status : null,
            is_string($customerId) ? $customerId : null,
            $page,
            $limit,
        );

        return new JsonResponse([
            'items' => array_map(fn (Loan $loan) => $this->serializer->summary($loan), $result['items']),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $result['total'],
                'pages' => (int) ceil(max(1, $result['total']) / $limit),
            ],
        ]);
    }

    #[Route('/{id}', name: 'api_loans_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanVoter::VIEW);

        $loan = $this->findOr404($id);
        if ($loan instanceof JsonResponse) {
            return $loan;
        }

        return new JsonResponse(['loan' => $this->withPermissions($loan)]);
    }

    #[Route('/{id}/repayments', name: 'api_loans_repayments_index', methods: ['GET'])]
    public function repayments(string $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanVoter::VIEW);

        $loan = $this->findOr404($id);
        if ($loan instanceof JsonResponse) {
            return $loan;
        }

        $items = array_map(
            fn (Repayment $repayment) => $this->serializer->repaymentDetail($repayment),
            $loan->getRepayments()->toArray(),
        );

        return new JsonResponse(['items' => $items]);
    }

    #[Route('/{id}/repayments', name: 'api_loans_repayments_create', methods: ['POST'])]
    public function recordRepayment(string $id, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanVoter::REPAY);

        $loan = $this->findOr404($id);
        if ($loan instanceof JsonResponse) {
            return $loan;
        }
        $user = $this->getUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        $p = $this->payload($request);
        $errors = [];

        $amount = $this->decimalString($p['amount'] ?? null);
        if ($amount === null) {
            $errors['amount'][] = 'Amount must be a valid number with at most 2 decimals.';
        } elseif (bccomp($amount, '0', 2) <= 0) {
            $errors['amount'][] = 'Amount must be greater than zero.';
        } elseif (bccomp($amount, self::MAX_MONEY, 2) > 0) {
            $errors['amount'][] = 'Amount is too large.';
        }

        $paymentDate = new \DateTimeImmutable('today');
        if (array_key_exists('paymentDate', $p) && $p['paymentDate'] !== null && $p['paymentDate'] !== '') {
            $raw = $p['paymentDate'];
            $parsed = is_string($raw) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $raw) : false;
            if (!$parsed instanceof \DateTimeImmutable || $parsed->format('Y-m-d') !== $raw) {
                $errors['paymentDate'][] = 'Payment date must be in YYYY-MM-DD format.';
            } else {
                $paymentDate = $parsed;
            }
        }

        $method = $p['method'] ?? null;
        if (!is_string($method) || !in_array($method, Repayment::METHODS, true)) {
            $errors['method'][] = 'Method must be one of: '.implode(', ', Repayment::METHODS).'.';
        }

        $note = null;
        if (array_key_exists('note', $p) && $p['note'] !== null) {
            if (!is_string($p['note'])) {
                $errors['note'][] = 'Note must be text.';
            } else {
                $note = trim($p['note']);
                if (mb_strlen($note) > 255) {
                    $errors['note'][] = 'Note must be at most 255 characters.';
                }
            }
        }

        if ($errors !== []) {
            return $this->validationError($errors);
        }

        try {
            $repayment = $this->repaymentService->record(
                $loan,
                $user,
                (string) $amount,
                $paymentDate,
                (string) $method,
                $note,
            );
        } catch (WorkflowException $e) {
            return $this->error($e->getMessage(), 409);
        }

        return new JsonResponse([
            'repayment' => $this->serializer->repaymentDetail($repayment),
            'loan' => $this->withPermissions($loan),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function withPermissions(Loan $loan): array
    {
        $data = $this->serializer->detail($loan);
        $data['permissions'] = [
            'canRecordRepayment' => $this->isGranted(LoanVoter::REPAY) && $loan->getStatus() !== Loan::STATUS_CLOSED,
        ];

        return $data;
    }

    private function findOr404(string $id): Loan|JsonResponse
    {
        if (!$this->isCanonicalUuid($id)) {
            return $this->error('Loan not found.', 404);
        }
        $loan = $this->loans->find($id);
        if (!$loan instanceof Loan) {
            return $this->error('Loan not found.', 404);
        }

        return $loan;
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
