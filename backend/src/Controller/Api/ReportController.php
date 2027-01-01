<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Entity\Customer;
use App\Entity\Loan;
use App\Security\Voter\CustomerVoter;
use App\Service\Export\CsvExporter;
use App\Service\Export\PdfExporter;
use App\Service\Import\CustomerImportService;
use App\Service\Report\ReportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/reports')]
final class ReportController extends AbstractController
{
    private const MAX_IMPORT_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private readonly ReportService $reports,
        private readonly CsvExporter $csvExporter,
        private readonly PdfExporter $pdfExporter,
        private readonly CustomerImportService $customerImport,
    ) {
    }

    #[Route('/overview', name: 'api_reports_overview', methods: ['GET'])]
    public function overview(): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return new JsonResponse($this->reports->overview());
    }

    #[Route(
        '/export/{type}',
        name: 'api_reports_export',
        methods: ['GET'],
        requirements: ['type' => 'customers|loans|repayments'],
    )]
    public function export(string $type, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $format = strtolower($this->queryString($request, 'format') ?? 'csv');
        $errors = [];
        if (!in_array($format, ['csv', 'pdf'], true)) {
            $errors['format'][] = 'Format must be csv or pdf.';
        }

        $report = match ($type) {
            'customers' => $this->customerReport($request, $errors),
            'loans' => $this->loanReport($request, $errors),
            'repayments' => $this->repaymentReport($request, $errors),
            default => null,
        };

        if ([] !== $errors || null === $report) {
            return $this->validationError($errors);
        }

        $generatedAt = new \DateTimeImmutable();
        if ('csv' === $format) {
            $content = $this->csvExporter->export($report['columns'], $report['rows']);
            $contentType = 'text/csv; charset=UTF-8';
        } else {
            $user = $this->getUser();
            $generatedBy = $user instanceof AppUser ? $user->getFullName() : 'System';
            $content = $this->pdfExporter->render(
                $report['title'],
                $report['pdfColumns'],
                $report['rows'],
                $report['filters'],
                $generatedBy,
                $generatedAt,
            );
            $contentType = 'application/pdf';
        }

        $filename = sprintf('%s-report-%s.%s', $type, $generatedAt->format('Y-m-d-His'), $format);

        return $this->downloadResponse($content, $contentType, $filename);
    }

    #[Route('/import/customers/template', name: 'api_reports_customer_import_template', methods: ['GET'])]
    public function customerImportTemplate(): Response
    {
        $this->denyAccessUnlessGranted(CustomerVoter::EDIT);

        $columns = array_map(
            static fn (string $header): array => ['key' => $header, 'label' => $header],
            CustomerImportService::TEMPLATE_HEADERS,
        );
        $csv = $this->csvExporter->export($columns, []);

        return $this->downloadResponse($csv, 'text/csv; charset=UTF-8', 'customer-import-template.csv');
    }

    #[Route('/import/customers', name: 'api_reports_customer_import', methods: ['POST'])]
    public function importCustomers(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(CustomerVoter::EDIT);

        $user = $this->getUser();
        if (!$user instanceof AppUser) {
            return $this->error('Authentication required.', 401);
        }

        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $this->validationError(['file' => ['A CSV file is required.']]);
        }
        if (!$file->isValid()) {
            return $this->validationError(['file' => ['The uploaded CSV file is invalid.']]);
        }
        if ($file->getSize() > self::MAX_IMPORT_BYTES) {
            return $this->validationError(['file' => ['The CSV file must be 2 MB or smaller.']]);
        }
        if ('csv' !== strtolower($file->getClientOriginalExtension())) {
            return $this->validationError(['file' => ['The file must be a CSV document.']]);
        }

        $content = $file->getContent();
        if (str_contains($content, "\0")) {
            return $this->validationError(['file' => ['The uploaded CSV file is invalid.']]);
        }

        $result = $this->customerImport->import($content, $user);
        if ([] !== $result['errors']) {
            return new JsonResponse([
                'message' => 'Validation failed.',
                'errors' => $result['errors'],
            ], 422);
        }

        return new JsonResponse([
            'message' => sprintf('Imported %d customer(s).', $result['imported']),
            'imported' => $result['imported'],
        ], 201);
    }

    /**
     * @param array<string, list<string>> $errors
     *
     * @return array{
     *     title: string,
     *     columns: list<array{key: string, label: string}>,
     *     pdfColumns: list<array{key: string, label: string}>,
     *     rows: list<array<string, scalar|null>>,
     *     filters: list<array{label: string, value: string}>
     * }|null
     */
    private function customerReport(Request $request, array &$errors): ?array
    {
        $status = $this->queryString($request, 'status');
        if (null !== $status && !in_array($status, [Customer::STATUS_ACTIVE, Customer::STATUS_ARCHIVED], true)) {
            $errors['status'][] = 'Invalid status filter.';
        }
        if ([] !== $errors) {
            return null;
        }

        return $this->reports->customers($status);
    }

    /**
     * @param array<string, list<string>> $errors
     *
     * @return array{
     *     title: string,
     *     columns: list<array{key: string, label: string}>,
     *     pdfColumns: list<array{key: string, label: string}>,
     *     rows: list<array<string, scalar|null>>,
     *     filters: list<array{label: string, value: string}>
     * }|null
     */
    private function loanReport(Request $request, array &$errors): ?array
    {
        $status = $this->queryString($request, 'status');
        if (null !== $status && !in_array($status, Loan::STATUSES, true)) {
            $errors['status'][] = 'Invalid status filter.';
        }
        if ([] !== $errors) {
            return null;
        }

        return $this->reports->loans($status);
    }

    /**
     * @param array<string, list<string>> $errors
     *
     * @return array{
     *     title: string,
     *     columns: list<array{key: string, label: string}>,
     *     pdfColumns: list<array{key: string, label: string}>,
     *     rows: list<array<string, scalar|null>>,
     *     filters: list<array{label: string, value: string}>
     * }|null
     */
    private function repaymentReport(Request $request, array &$errors): ?array
    {
        $from = $this->parseDate($this->queryString($request, 'from'), 'from', $errors);
        $to = $this->parseDate($this->queryString($request, 'to'), 'to', $errors);
        if ($from instanceof \DateTimeImmutable && $to instanceof \DateTimeImmutable && $from > $to) {
            $errors['from'][] = 'From date must be on or before to date.';
        }
        if ([] !== $errors) {
            return null;
        }

        return $this->reports->repayments($from, $to);
    }

    private function downloadResponse(string $content, string $contentType, string $filename): Response
    {
        $response = new Response($content, Response::HTTP_OK, [
            'Content-Type' => $contentType,
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
            'Content-Length' => (string) strlen($content),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        return $response;
    }

    private function queryString(Request $request, string $key): ?string
    {
        $value = $request->query->all()[$key] ?? null;
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return '' === $value ? null : $value;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function parseDate(?string $raw, string $field, array &$errors): ?\DateTimeImmutable
    {
        if (null === $raw) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        $problems = \DateTimeImmutable::getLastErrors();
        if (!$date instanceof \DateTimeImmutable
            || $date->format('Y-m-d') !== $raw
            || ($problems !== false && ($problems['warning_count'] > 0 || $problems['error_count'] > 0))
        ) {
            $errors[$field][] = 'Date must use YYYY-MM-DD format.';

            return null;
        }

        return $date;
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function validationError(array $errors): JsonResponse
    {
        return new JsonResponse([
            'message' => 'Validation failed.',
            'errors' => $errors !== [] ? $errors : new \stdClass(),
        ], 422);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['message' => $message, 'errors' => new \stdClass()], $status);
    }
}
