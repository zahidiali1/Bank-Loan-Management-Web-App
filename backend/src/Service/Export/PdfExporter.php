<?php

declare(strict_types=1);

namespace App\Service\Export;

use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

/**
 * Renders report tables into downloadable PDF documents with Dompdf.
 */
final class PdfExporter
{
    public function __construct(
        private readonly Environment $twig,
    ) {
    }

    /**
     * @param list<array{key: string, label: string}> $columns
     * @param list<array<string, scalar|null>> $rows
     * @param list<array{label: string, value: string}> $filters
     */
    public function render(
        string $title,
        array $columns,
        array $rows,
        array $filters,
        string $generatedBy,
        \DateTimeImmutable $generatedAt,
    ): string {
        $html = $this->twig->render('pdf/report.html.twig', [
            'title' => $title,
            'columns' => $columns,
            'rows' => $rows,
            'filters' => $filters,
            'generatedBy' => $generatedBy,
            'generatedAt' => $generatedAt,
        ]);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $output = $dompdf->output();
        if ('' === $output) {
            throw new \RuntimeException('Unable to generate the PDF report.');
        }

        return $output;
    }
}
