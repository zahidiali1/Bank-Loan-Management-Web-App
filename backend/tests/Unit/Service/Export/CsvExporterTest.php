<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Export;

use App\Service\Export\CsvExporter;
use PHPUnit\Framework\TestCase;

final class CsvExporterTest extends TestCase
{
    public function testBuildsUtf8CsvWithHeadersAndRows(): void
    {
        $exporter = new CsvExporter();

        $csv = $exporter->export(
            [
                ['key' => 'reference', 'label' => 'Reference'],
                ['key' => 'customer', 'label' => 'Customer'],
                ['key' => 'amount', 'label' => 'Amount'],
            ],
            [
                ['reference' => 'LN-001', 'customer' => 'Sara El Amrani', 'amount' => '1200.50'],
                ['reference' => 'LN-002', 'customer' => 'Youssef, "Y" Bennani', 'amount' => null],
            ],
        );

        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = preg_split('/\r\n|\r|\n/', substr($csv, 3)) ?: [];
        self::assertSame('reference,customer,amount', $lines[0]);
        self::assertSame('LN-001,"Sara El Amrani",1200.50', $lines[1]);
        self::assertSame('LN-002,"Youssef, ""Y"" Bennani",', $lines[2]);
    }

    public function testNeutralisesSpreadsheetFormulaCells(): void
    {
        $exporter = new CsvExporter();

        $csv = $exporter->export(
            [
                ['key' => 'value', 'label' => 'Value'],
            ],
            [
                ['value' => '=SUM(A1:A3)'],
                ['value' => '+cmd'],
                ['value' => '-1+1'],
                ['value' => '@import'],
                ['value' => 'Normal text'],
            ],
        );

        $lines = explode("\n", trim(substr($csv, 3)));
        self::assertSame("'=SUM(A1:A3)", $lines[1]);
        self::assertSame("'+cmd", $lines[2]);
        self::assertSame("'-1+1", $lines[3]);
        self::assertSame("'@import", $lines[4]);
        self::assertSame('"Normal text"', $lines[5]);
    }

    public function testEmptyRowsStillProduceHeaderOnlyDocument(): void
    {
        $exporter = new CsvExporter();

        $csv = $exporter->export(
            [
                ['key' => 'firstName', 'label' => 'First name'],
                ['key' => 'lastName', 'label' => 'Last name'],
            ],
            [],
        );

        self::assertSame("\xEF\xBB\xBFfirstName,lastName\n", $csv);
    }
}
