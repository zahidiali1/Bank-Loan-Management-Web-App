<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Import;

use App\Service\Import\CsvImporter;
use PHPUnit\Framework\TestCase;

final class CsvImporterTest extends TestCase
{
    public function testReadsCommaSeparatedCsvWithBomAndSkipsBlankLines(): void
    {
        $importer = new CsvImporter();
        $content = "\xEF\xBB\xBFfirstName,lastName,monthlyIncome\r\n"
            ."Sara,El Amrani,12000.00\r\n"
            ."\r\n"
            ."Youssef,Bennani,8500.50\r\n";

        $result = $importer->read($content);

        self::assertSame(['firstName', 'lastName', 'monthlyIncome'], $result['headers']);
        self::assertSame([
            ['line' => 2, 'values' => ['Sara', 'El Amrani', '12000.00']],
            ['line' => 4, 'values' => ['Youssef', 'Bennani', '8500.50']],
        ], $result['records']);
    }

    public function testDetectsSemicolonAndTabDelimiters(): void
    {
        $importer = new CsvImporter();

        $semicolon = $importer->read("firstName;lastName;city\nSara;El Amrani;Casablanca\n");
        self::assertSame(['firstName', 'lastName', 'city'], $semicolon['headers']);
        self::assertSame(['Sara', 'El Amrani', 'Casablanca'], $semicolon['records'][0]['values']);

        $tab = $importer->read("firstName\tlastName\tcity\nSara\tEl Amrani\tCasablanca\n");
        self::assertSame(['firstName', 'lastName', 'city'], $tab['headers']);
        self::assertSame(['Sara', 'El Amrani', 'Casablanca'], $tab['records'][0]['values']);
    }

    public function testPreservesQuotedNewlinesInsideRecords(): void
    {
        $importer = new CsvImporter();
        $content = "firstName,notes\n\"Sara\",\"Line one\nLine two\"\nYoussef,Simple\n";

        $result = $importer->read($content);

        self::assertSame("Line one\nLine two", $result['records'][0]['values'][1]);
        self::assertSame(2, $result['records'][0]['line']);
        self::assertSame(4, $result['records'][1]['line']);
    }

    public function testRejectsEmptyFilesAndMissingHeader(): void
    {
        $importer = new CsvImporter();

        try {
            $importer->read("  \n\t\n");
            self::fail('Expected an InvalidArgumentException for empty content.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('The CSV file is empty.', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The CSV file has no header row.');
        $importer->read(",,,\nSara,El Amrani\n");
    }
}
