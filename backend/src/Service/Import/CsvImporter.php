<?php

declare(strict_types=1);

namespace App\Service\Import;

/**
 * Parses uploaded CSV documents with support for comma, semicolon and tab delimiters.
 */
final class CsvImporter
{
    /**
     * @return array{
     *     headers: list<string>,
     *     records: list<array{line: int, values: list<string>}>
     * }
     */
    public function read(string $content): array
    {
        if ('' === trim($content)) {
            throw new \InvalidArgumentException('The CSV file is empty.');
        }

        $stream = fopen('php://temp', 'r+');
        if (false === $stream) {
            throw new \RuntimeException('Unable to read the CSV file.');
        }

        try {
            fwrite($stream, $content);
            rewind($stream);

            $delimiter = $this->detectDelimiter($content);
            $rawHeaders = fgetcsv($stream, 0, $delimiter, '"', '');
            if (!is_array($rawHeaders) || [] === array_filter($rawHeaders, static fn (?string $cell): bool => null !== $cell && '' !== trim($cell))) {
                throw new \InvalidArgumentException('The CSV file has no header row.');
            }

            $headers = array_map(static fn (?string $cell): string => trim((string) $cell), $rawHeaders);
            if (isset($headers[0]) && str_starts_with($headers[0], "\xEF\xBB\xBF")) {
                $headers[0] = substr($headers[0], 3);
            }

            $records = [];
            while (true) {
                $startOffset = (int) ftell($stream);
                $row = fgetcsv($stream, 0, $delimiter, '"', '');
                if (false === $row) {
                    break;
                }
                if ([] === array_filter($row, static fn (?string $cell): bool => null !== $cell && '' !== trim($cell))) {
                    continue;
                }
                $records[] = [
                    'line' => preg_match_all('/\r\n|\r|\n/', substr($content, 0, $startOffset)) + 1,
                    'values' => array_map(static fn (?string $cell): string => (string) $cell, $row),
                ];
            }

            return ['headers' => $headers, 'records' => $records];
        } finally {
            fclose($stream);
        }
    }

    private function detectDelimiter(string $content): string
    {
        $firstLine = strtok($content, "\r\n");
        if (false === $firstLine) {
            return ',';
        }

        $counts = [
            ',' => substr_count($firstLine, ','),
            ';' => substr_count($firstLine, ';'),
            "\t" => substr_count($firstLine, "\t"),
        ];
        arsort($counts);

        return (string) array_key_first($counts);
    }
}
