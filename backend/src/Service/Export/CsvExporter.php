<?php

declare(strict_types=1);

namespace App\Service\Export;

use League\Csv\Writer;

/**
 * Builds spreadsheet-friendly CSV documents from report columns and rows.
 */
final class CsvExporter
{
    /**
     * @param list<array{key: string, label: string}> $columns
     * @param iterable<array<string, scalar|null>> $rows
     */
    public function export(array $columns, iterable $rows): string
    {
        $writer = Writer::fromString('');
        $writer->setDelimiter(',');
        $writer->setEnclosure('"');
        $writer->setEscape('');
        $writer->setOutputBOM("\xEF\xBB\xBF");

        $keys = array_column($columns, 'key');
        $writer->insertOne($keys);

        foreach ($rows as $row) {
            $line = [];
            foreach ($keys as $key) {
                $value = $row[$key] ?? '';
                $line[] = $this->safeCell($value === null ? '' : (string) $value);
            }
            $writer->insertOne($line);
        }

        return $writer->toString();
    }

    /**
     * Neutralises spreadsheet formula injection while keeping ordinary values untouched.
     */
    private function safeCell(string $value): string
    {
        if ('' !== $value && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
