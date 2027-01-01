<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AppUser;
use App\Service\Database\DatabaseBrowserService;
use App\Service\Database\DatabaseSqlException;
use App\Service\Database\DatabaseValidationException;
use App\Service\Export\CsvExporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Schema-faithful database workspace for administrators: browse and edit the
 * real tables (the same ones visible in pgAdmin), export them as CSV and run
 * raw SQL. All routes require ROLE_ADMIN.
 */
#[Route('/api/admin/database')]
#[IsGranted(AppUser::ROLE_ADMIN)]
final class DatabaseAdminController extends AbstractController
{
    public function __construct(
        private readonly DatabaseBrowserService $browser,
        private readonly CsvExporter $csvExporter,
    ) {
    }

    #[Route('/tables', name: 'api_admin_database_tables', methods: ['GET'])]
    public function tables(): JsonResponse
    {
        return new JsonResponse(['items' => $this->browser->listTables()]);
    }

    #[Route('/tables/{table}', name: 'api_admin_database_table_show', methods: ['GET'])]
    public function table(string $table): JsonResponse
    {
        $detail = $this->browser->tableDetail($table);
        if ($detail === null) {
            return $this->notFound();
        }

        return new JsonResponse(['table' => $detail]);
    }

    #[Route('/tables', name: 'api_admin_database_table_create', methods: ['POST'])]
    public function createTable(Request $request): JsonResponse
    {
        $payload = $this->payload($request);

        try {
            $table = $this->browser->createTable(
                $payload['name'] ?? null,
                $payload['idType'] ?? 'serial',
                $payload['columns'] ?? [],
            );
        } catch (DatabaseValidationException $e) {
            return $this->validationError(['form' => [$e->getMessage()]]);
        }

        return new JsonResponse(['table' => $table], Response::HTTP_CREATED);
    }

    #[Route('/tables/{table}/columns', name: 'api_admin_database_column_add', methods: ['POST'])]
    public function addColumn(string $table, Request $request): JsonResponse
    {
        if (!$this->browser->tableExists($table)) {
            return $this->notFound();
        }
        $payload = $this->payload($request);

        try {
            $detail = $this->browser->addColumn($table, $payload);
        } catch (DatabaseValidationException $e) {
            return $this->validationError(['form' => [$e->getMessage()]]);
        }

        return new JsonResponse(['table' => $detail], Response::HTTP_CREATED);
    }

    #[Route('/tables/{table}/rows', name: 'api_admin_database_rows', methods: ['GET'])]
    public function rows(string $table, Request $request): JsonResponse
    {
        if (!$this->browser->tableExists($table)) {
            return $this->notFound();
        }

        $sortBy = $this->stringQuery($request, 'sortBy');
        $sortDir = $this->stringQuery($request, 'sortDir');
        if ($sortDir !== null && !in_array(strtolower($sortDir), ['asc', 'desc'], true)) {
            return $this->validationError(['sortDir' => ['Sort direction must be asc or desc.']]);
        }

        try {
            $result = $this->browser->listRows($table, [
                'q' => $this->stringQuery($request, 'q'),
                'sortBy' => $sortBy,
                'sortDir' => $sortDir,
                'page' => (int) $request->query->get('page', 1),
                'limit' => (int) $request->query->get('limit', 25),
            ]);
        } catch (DatabaseValidationException $e) {
            return $this->validationError(['sortBy' => [$e->getMessage()]]);
        }

        return new JsonResponse($result);
    }

    #[Route('/tables/{table}/export', name: 'api_admin_database_export', methods: ['GET'])]
    public function export(string $table, Request $request): Response
    {
        $detail = $this->browser->tableDetail($table);
        if ($detail === null) {
            return $this->notFound();
        }

        $rows = $this->browser->exportRows($table, [
            'q' => $this->stringQuery($request, 'q'),
            'sortBy' => $this->stringQuery($request, 'sortBy'),
            'sortDir' => $this->stringQuery($request, 'sortDir'),
        ]);

        $columns = array_map(
            static fn (array $c): array => ['key' => $c['name'], 'label' => $c['name']],
            $detail['columns'],
        );
        $csvRows = array_map([$this, 'scalarizeForCsv'], $rows);
        $csv = $this->csvExporter->export($columns, $csvRows);
        $filename = sprintf('%s-export-%s.csv', $table, (new \DateTimeImmutable())->format('Y-m-d-His'));

        return new Response($csv, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
            'Content-Length' => (string) strlen($csv),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    #[Route('/tables/{table}/rows', name: 'api_admin_database_row_create', methods: ['POST'])]
    public function createRow(string $table, Request $request): JsonResponse
    {
        if (!$this->browser->tableExists($table)) {
            return $this->notFound();
        }
        $payload = $this->payload($request);
        $values = $payload['values'] ?? $payload;
        if (!is_array($values)) {
            return $this->validationError(['values' => ['Row values must be an object.']]);
        }

        try {
            $row = $this->browser->insertRow($table, $values);
        } catch (DatabaseValidationException $e) {
            return $this->validationError(['form' => [$e->getMessage()]]);
        }

        return new JsonResponse(['row' => $row], Response::HTTP_CREATED);
    }

    #[Route('/tables/{table}/rows/update', name: 'api_admin_database_row_update', methods: ['POST'])]
    public function updateRow(string $table, Request $request): JsonResponse
    {
        if (!$this->browser->tableExists($table)) {
            return $this->notFound();
        }
        $payload = $this->payload($request);
        $primaryKey = $payload['primaryKey'] ?? null;
        $values = $payload['values'] ?? null;
        if (!is_array($primaryKey) || !is_array($values)) {
            return $this->validationError(['form' => ['Both primaryKey and values objects are required.']]);
        }

        try {
            $row = $this->browser->updateRow($table, $primaryKey, $values);
        } catch (DatabaseValidationException $e) {
            return $this->validationError(['form' => [$e->getMessage()]]);
        }

        return new JsonResponse(['row' => $row]);
    }

    #[Route('/tables/{table}/rows/delete', name: 'api_admin_database_row_delete', methods: ['POST'])]
    public function deleteRow(string $table, Request $request): JsonResponse
    {
        if (!$this->browser->tableExists($table)) {
            return $this->notFound();
        }
        $payload = $this->payload($request);
        $primaryKey = $payload['primaryKey'] ?? null;
        if (!is_array($primaryKey)) {
            return $this->validationError(['primaryKey' => ['Primary key values are required.']]);
        }

        try {
            $this->browser->deleteRow($table, $primaryKey);
        } catch (DatabaseValidationException $e) {
            return $this->validationError(['form' => [$e->getMessage()]]);
        }

        return new JsonResponse(['message' => 'Row deleted.']);
    }

    #[Route('/sql', name: 'api_admin_database_sql', methods: ['POST'])]
    public function sql(Request $request): JsonResponse
    {
        $payload = $this->payload($request);
        $sql = $payload['sql'] ?? null;
        if (!is_string($sql) || trim($sql) === '') {
            return $this->validationError(['sql' => ['An SQL statement is required.']]);
        }

        try {
            $result = $this->browser->executeSql($sql);
        } catch (DatabaseSqlException $e) {
            return new JsonResponse([
                'message' => 'SQL execution failed.',
                'error' => $e->getMessage(),
            ], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($result);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, scalar|null>
     */
    private function scalarizeForCsv(array $row): array
    {
        $out = [];
        foreach ($row as $key => $value) {
            if (is_array($value) || is_object($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE);
            } elseif (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            $out[$key] = $value === null ? null : (string) $value;
        }

        return $out;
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
            $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function notFound(): JsonResponse
    {
        return new JsonResponse(['message' => 'Table not found.', 'errors' => new \stdClass()], Response::HTTP_NOT_FOUND);
    }

    /**
     * @param array<string, list<string>> $errors
     */
    private function validationError(array $errors): JsonResponse
    {
        return new JsonResponse([
            'message' => 'Validation failed.',
            'errors' => $errors !== [] ? $errors : new \stdClass(),
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
