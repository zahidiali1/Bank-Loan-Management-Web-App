<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Customer;
use App\Entity\LoanOffer;
use App\Repository\CustomerRepository;
use App\Repository\LoanOfferRepository;
use App\Security\Voter\LoanOfferVoter;
use App\Service\Loan\AmortizationService;
use App\Service\Loan\EligibilityService;
use App\Service\Loan\LoanCalculator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

#[Route('/api/loan-simulations')]
final class LoanSimulationController extends AbstractController
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly LoanOfferRepository $offers,
        private readonly LoanCalculator $calculator,
        private readonly AmortizationService $amortization,
        private readonly EligibilityService $eligibility,
    ) {
    }

    #[Route('', name: 'api_loan_simulations_create', methods: ['POST'])]
    public function simulate(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanOfferVoter::VIEW);

        $p = $this->payload($request);
        $errors = $this->validate($p, true);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $customer = $this->customers->find($p['customerId']);
        if (!$customer instanceof Customer) {
            return $this->error('Customer not found.', 404);
        }
        $offer = $this->offers->find($p['offerId']);
        if (!$offer instanceof LoanOffer) {
            return $this->error('Loan offer not found.', 404);
        }

        $amount = (string) $p['amount'];
        $term = (int) $p['termMonths'];
        $calculation = $this->calculator->calculate($offer, $amount, $term);
        $eligibility = $this->eligibility->evaluate($customer, $offer, $amount, $term, $calculation['monthlyPayment']);
        $schedule = $this->amortization->schedule($offer, $amount, $term);

        return new JsonResponse([
            'customer' => $this->customerSummary($customer),
            'offer' => $this->offerSummary($offer),
            'eligibility' => $eligibility,
            'calculation' => $calculation,
            'schedule' => $schedule,
        ]);
    }

    #[Route('/compare', name: 'api_loan_simulations_compare', methods: ['POST'])]
    public function compare(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LoanOfferVoter::VIEW);

        $p = $this->payload($request);
        $errors = $this->validate($p, false);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $customer = $this->customers->find($p['customerId']);
        if (!$customer instanceof Customer) {
            return $this->error('Customer not found.', 404);
        }

        $amount = (string) $p['amount'];
        $term = (int) $p['termMonths'];
        $items = [];
        foreach ($this->offers->findBy(['isActive' => true], ['name' => 'ASC']) as $offer) {
            if (!$offer instanceof LoanOffer) {
                continue;
            }
            $inRange = $this->inRange($amount, $term, $offer);
            $calculation = $inRange
                ? $this->calculator->calculate($offer, $amount, $term)
                : null;
            $eligibility = $this->eligibility->evaluate(
                $customer,
                $offer,
                $amount,
                $term,
                $calculation['monthlyPayment'] ?? '0.00',
            );

            $items[] = [
                'offer' => $this->offerSummary($offer),
                'eligible' => $eligibility['eligible'] && $inRange,
                'reasons' => $eligibility['reasons'],
                'calculation' => $calculation,
            ];
        }

        usort($items, static function (array $a, array $b): int {
            if ($a['eligible'] !== $b['eligible']) {
                return $a['eligible'] ? -1 : 1;
            }
            $pa = $a['calculation']['monthlyPayment'] ?? null;
            $pb = $b['calculation']['monthlyPayment'] ?? null;
            if ($pa !== null && $pb !== null) {
                $cmp = bccomp($pa, $pb, 2);
                if ($cmp !== 0) {
                    return $cmp;
                }
            }

            return strcmp($a['offer']['name'], $b['offer']['name']);
        });

        return new JsonResponse([
            'customer' => $this->customerSummary($customer),
            'amount' => $amount,
            'termMonths' => $term,
            'items' => $items,
        ]);
    }

    /**
     * @param array<string,mixed> $p
     * @return array<string,string[]>
     */
    private function validate(array $p, bool $needsOffer): array
    {
        $errors = [];
        foreach (['customerId', 'amount', 'termMonths'] as $field) {
            if (!isset($p[$field]) || $p[$field] === '') {
                $errors[$field][] = sprintf('%s is required.', $field);
            }
        }
        if ($needsOffer && (!isset($p['offerId']) || $p['offerId'] === '')) {
            $errors['offerId'][] = 'offerId is required.';
        }
        if (isset($p['customerId']) && (!is_string($p['customerId']) || !Uuid::isValid($p['customerId']))) {
            $errors['customerId'][] = 'customerId must be a valid UUID.';
        }
        if ($needsOffer && isset($p['offerId']) && (!is_string($p['offerId']) || !Uuid::isValid($p['offerId']))) {
            $errors['offerId'][] = 'offerId must be a valid UUID.';
        }

        if (isset($p['amount']) && $this->decimalString($p['amount']) === null) {
            $errors['amount'][] = 'Amount must be a valid number with at most 2 decimals.';
        } elseif (isset($p['amount']) && bccomp((string) $p['amount'], '0', 2) <= 0) {
            $errors['amount'][] = 'Amount must be greater than zero.';
        }
        if (isset($p['termMonths'])) {
            $raw = $p['termMonths'];
            if (!is_int($raw) && !(is_string($raw) && preg_match('/^\d+$/', $raw))) {
                $errors['termMonths'][] = 'Term must be a positive integer.';
            } elseif ((int) $raw < 1 || (int) $raw > 600) {
                $errors['termMonths'][] = 'Term must be between 1 and 600 months.';
            }
        }

        return $errors;
    }

    private function inRange(string $amount, int $term, LoanOffer $offer): bool
    {
        return bccomp($amount, $offer->getMinAmount(), 2) >= 0
            && bccomp($amount, $offer->getMaxAmount(), 2) <= 0
            && $term >= $offer->getMinTermMonths()
            && $term <= $offer->getMaxTermMonths();
    }

    /** @return array<string,mixed> */
    private function customerSummary(Customer $c): array
    {
        return [
            'id' => (string) $c->getId(),
            'name' => $c->getFirstName().' '.$c->getLastName(),
            'country' => $c->getCountry(),
        ];
    }

    /** @return array<string,mixed> */
    private function offerSummary(LoanOffer $o): array
    {
        return [
            'id' => (string) $o->getId(),
            'name' => $o->getName(),
            'type' => $o->getType(),
            'currency' => $o->getCurrency(),
            'annualInterestRate' => $o->getAnnualInterestRate(),
        ];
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
