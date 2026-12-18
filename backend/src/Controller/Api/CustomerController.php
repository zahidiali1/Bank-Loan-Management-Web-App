<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use App\Security\Voter\CustomerVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/customers')]
final class CustomerController extends AbstractController
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'api_customers_index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(CustomerVoter::VIEW);

        $page = max(1, (int) $request->query->get('page', 1));
        $limit = min(100, max(1, (int) $request->query->get('limit', 20)));
        $q = $request->query->get('q');
        $status = $request->query->get('status');

        $result = $this->customers->search(is_string($q) ? $q : null, is_string($status) ? $status : null, $page, $limit);

        return new JsonResponse([
            'items' => array_map(fn (Customer $c) => $this->serialize($c), $result['items']),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $result['total'],
                'pages' => (int) ceil(max(1, $result['total']) / $limit),
            ],
        ]);
    }

    #[Route('/{id}', name: 'api_customers_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $customer = $this->findOr404($id);
        if ($customer instanceof JsonResponse) {
            return $customer;
        }
        $this->denyAccessUnlessGranted(CustomerVoter::VIEW, $customer);

        return new JsonResponse(['customer' => $this->serialize($customer)]);
    }

    #[Route('', name: 'api_customers_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(CustomerVoter::EDIT);

        $payload = $this->payload($request);
        $customer = new Customer();
        $errors = $this->apply($customer, $payload, true);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $user = $this->getUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }
        $customer->setCreatedBy($user);

        $this->em->persist($customer);
        $this->em->flush();

        return new JsonResponse(['customer' => $this->serialize($customer)], 201);
    }

    #[Route('/{id}', name: 'api_customers_update', methods: ['PUT', 'PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $customer = $this->findOr404($id);
        if ($customer instanceof JsonResponse) {
            return $customer;
        }
        $this->denyAccessUnlessGranted(CustomerVoter::EDIT, $customer);

        $payload = $this->payload($request);
        $errors = $this->apply($customer, $payload, false);
        if ($errors !== []) {
            return $this->validationError($errors);
        }

        $this->em->flush();

        return new JsonResponse(['customer' => $this->serialize($customer)]);
    }

    #[Route('/{id}/archive', name: 'api_customers_archive', methods: ['POST'])]
    public function archive(string $id): JsonResponse
    {
        $customer = $this->findOr404($id);
        if ($customer instanceof JsonResponse) {
            return $customer;
        }
        $this->denyAccessUnlessGranted(CustomerVoter::DELETE, $customer);

        $customer->archive();
        $this->em->flush();

        return new JsonResponse(['customer' => $this->serialize($customer)]);
    }

    private function findOr404(string $id): Customer|JsonResponse
    {
        $customer = $this->customers->find($id);
        if (!$customer instanceof Customer) {
            return $this->error('Customer not found.', 404);
        }

        return $customer;
    }

    /**
     * @param array<string, mixed> $p
     * @return array<string, string[]>
     */
    private function apply(Customer $c, array $p, bool $isCreate): array
    {
        $errors = [];

        $get = static fn (string $key): mixed => array_key_exists($key, $p) ? $p[$key] : null;
        $str = static function (mixed $v): ?string {
            return is_string($v) ? $v : null;
        };

        if ($isCreate || array_key_exists('firstName', $p)) {
            $v = trim((string) $str($get('firstName')));
            if ($v === '') {
                $errors['firstName'][] = 'First name is required.';
            } else {
                $c->setFirstName($v);
            }
        }
        if ($isCreate || array_key_exists('lastName', $p)) {
            $v = trim((string) $str($get('lastName')));
            if ($v === '') {
                $errors['lastName'][] = 'Last name is required.';
            } else {
                $c->setLastName($v);
            }
        }
        if ($isCreate || array_key_exists('nationalId', $p)) {
            $v = trim((string) $str($get('nationalId')));
            if ($v === '') {
                $errors['nationalId'][] = 'National ID is required.';
            } else {
                $c->setNationalId($v);
            }
        }
        if ($isCreate || array_key_exists('dateOfBirth', $p)) {
            $raw = $str($get('dateOfBirth'));
            if ($raw === null || trim($raw) === '') {
                $errors['dateOfBirth'][] = 'Date of birth is required.';
            } else {
                $dob = \DateTimeImmutable::createFromFormat('Y-m-d', $raw) ?: null;
                $errs = \DateTimeImmutable::getLastErrors();
                if (!$dob || ($errs !== false && ($errs['warning_count'] > 0 || $errs['error_count'] > 0))) {
                    $errors['dateOfBirth'][] = 'Date of birth must be YYYY-MM-DD.';
                } else {
                    $c->setDateOfBirth($dob->setTime(0, 0));
                }
            }
        }
        if ($isCreate || array_key_exists('addressLine1', $p)) {
            $v = trim((string) $str($get('addressLine1')));
            if ($v === '') {
                $errors['addressLine1'][] = 'Address line 1 is required.';
            } else {
                $c->setAddressLine1($v);
            }
        }
        if ($isCreate || array_key_exists('city', $p)) {
            $v = trim((string) $str($get('city')));
            if ($v === '') {
                $errors['city'][] = 'City is required.';
            } else {
                $c->setCity($v);
            }
        }
        if ($isCreate || array_key_exists('country', $p)) {
            $v = trim((string) $str($get('country')));
            if ($v === '') {
                $errors['country'][] = 'Country is required.';
            } else {
                $c->setCountry($v);
            }
        }
        if ($isCreate || array_key_exists('employmentStatus', $p)) {
            $v = (string) $str($get('employmentStatus'));
            if (!in_array($v, Customer::EMPLOYMENT_STATUSES, true)) {
                $errors['employmentStatus'][] = 'Invalid employment status.';
            } else {
                $c->setEmploymentStatus($v);
            }
        }
        if ($isCreate || array_key_exists('monthlyIncome', $p)) {
            $v = $this->decimalString($get('monthlyIncome'));
            if ($v === null || bccomp($v, '0', 2) < 0) {
                $errors['monthlyIncome'][] = 'Monthly income must be zero or greater.';
            } else {
                $c->setMonthlyIncome($v);
            }
        }
        if (array_key_exists('monthlyDebts', $p) || $isCreate) {
            $raw = $get('monthlyDebts');
            $v = $this->decimalString($raw ?? '0');
            if ($v === null || bccomp($v, '0', 2) < 0) {
                $errors['monthlyDebts'][] = 'Monthly debts must be zero or greater.';
            } else {
                $c->setMonthlyDebts($v);
            }
        }

        if (array_key_exists('externalRef', $p)) {
            $c->setExternalRef($str($get('externalRef')));
        }
        if (array_key_exists('email', $p)) {
            $email = $str($get('email'));
            if ($email !== null && trim($email) !== '' && !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
                $errors['email'][] = 'Email is invalid.';
            } else {
                $c->setEmail($email);
            }
        }
        if (array_key_exists('phone', $p)) {
            $c->setPhone($str($get('phone')));
        }
        if (array_key_exists('addressLine2', $p)) {
            $c->setAddressLine2($str($get('addressLine2')));
        }
        if (array_key_exists('employerName', $p)) {
            $c->setEmployerName($str($get('employerName')));
        }
        if (array_key_exists('notes', $p)) {
            $c->setNotes($str($get('notes')));
        }
        if (array_key_exists('creditScore', $p)) {
            $raw = $get('creditScore');
            if ($raw === null || $raw === '') {
                $c->setCreditScore(null);
            } elseif (is_int($raw) || (is_string($raw) && preg_match('/^-?\d+$/', $raw))) {
                $score = (int) $raw;
                if ($score < 300 || $score > 850) {
                    $errors['creditScore'][] = 'Credit score must be between 300 and 850.';
                } else {
                    $c->setCreditScore($score);
                }
            } else {
                $errors['creditScore'][] = 'Credit score must be an integer.';
            }
        }

        // uniqueness checks (simple; DB also enforces)
        if ($c->getNationalId() !== '') {
            $existing = $this->customers->findOneBy(['nationalId' => $c->getNationalId()]);
            if ($existing && (string) $existing->getId() !== (string) $c->getId()) {
                $errors['nationalId'][] = 'This national ID is already used.';
            }
        }
        if ($c->getExternalRef() !== null) {
            $existing = $this->customers->findOneBy(['externalRef' => $c->getExternalRef()]);
            if ($existing && (string) $existing->getId() !== (string) $c->getId()) {
                $errors['externalRef'][] = 'This external reference is already used.';
            }
        }

        return $errors;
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
     * @return array<string, mixed>
     */
    private function serialize(Customer $c): array
    {
        return [
            'id' => (string) $c->getId(),
            'externalRef' => $c->getExternalRef(),
            'firstName' => $c->getFirstName(),
            'lastName' => $c->getLastName(),
            'email' => $c->getEmail(),
            'phone' => $c->getPhone(),
            'dateOfBirth' => $c->getDateOfBirth()?->format('Y-m-d'),
            'nationalId' => $c->getNationalId(),
            'addressLine1' => $c->getAddressLine1(),
            'addressLine2' => $c->getAddressLine2(),
            'city' => $c->getCity(),
            'country' => $c->getCountry(),
            'employmentStatus' => $c->getEmploymentStatus(),
            'employerName' => $c->getEmployerName(),
            'monthlyIncome' => $c->getMonthlyIncome(),
            'monthlyDebts' => $c->getMonthlyDebts(),
            'creditScore' => $c->getCreditScore(),
            'status' => $c->getStatus(),
            'notes' => $c->getNotes(),
            'createdById' => $c->getCreatedBy() ? (string) $c->getCreatedBy()->getId() : null,
            'createdAt' => $c->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $c->getUpdatedAt()->format(DATE_ATOM),
            'archivedAt' => $c->getArchivedAt()?->format(DATE_ATOM),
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
