<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Repayment;
use App\Repository\RepaymentRepository;
use App\Security\Voter\LoanVoter;
use App\Service\Loan\LoanSerializer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/repayments')]
final class RepaymentController extends AbstractController
{
    public function __construct(
        private readonly RepaymentRepository $repayments,
        private readonly LoanSerializer $serializer,
    ) {
    }

    #[Route('', name: 'api_repayments_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanVoter::VIEW);

        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 20)));
        $q = $request->query->get('q');
        $loanId = $request->query->get('loanId');
        $method = $request->query->get('method');

        $errors = [];
        if (is_string($loanId) && $loanId !== '' && !$this->isCanonicalUuid($loanId)) {
            $errors['loanId'][] = 'loanId must be a valid UUID.';
        }
        if (is_string($method) && $method !== '' && !in_array($method, Repayment::METHODS, true)) {
            $errors['method'][] = 'Invalid method filter.';
        }
        if ($errors !== []) {
            return new JsonResponse(['message' => 'Validation failed.', 'errors' => $errors], 422);
        }

        $result = $this->repayments->search(
            is_string($q) ? $q : null,
            is_string($loanId) ? $loanId : null,
            is_string($method) ? $method : null,
            $page,
            $limit,
        );

        return new JsonResponse([
            'items' => array_map(fn (Repayment $repayment) => $this->serializer->repaymentSummary($repayment), $result['items']),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $result['total'],
                'pages' => (int) ceil(max(1, $result['total']) / $limit),
            ],
        ]);
    }

    #[Route('/{id}', name: 'api_repayments_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanVoter::VIEW);

        if (!$this->isCanonicalUuid($id)) {
            return new JsonResponse(['message' => 'Repayment not found.'], 404);
        }
        $repayment = $this->repayments->find($id);
        if (!$repayment instanceof Repayment) {
            return new JsonResponse(['message' => 'Repayment not found.'], 404);
        }

        return new JsonResponse(['repayment' => $this->serializer->repaymentDetail($repayment)]);
    }

    private function isCanonicalUuid(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
