<?php

namespace App\Services;

use InvalidArgumentException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads a salary scale laid out with one grade per row: the grade in the first column
 * and the amount for each step in the columns after it. Accepts .csv and .xlsx files.
 * Title rows above the table and an optional header row ("Grade, Step 1, Step 2 …") are skipped.
 */
class SalaryScaleFileReader
{
    /**
     * @return array{points: array<int, array{grade: string, step: int, amount: float}>, grades: array<int, string>, max_step: int}
     *
     * @throws InvalidArgumentException When the file cannot be read or holds no grades.
     */
    public function read(string $path, ?string $originalName = null): array
    {
        $extension = strtolower(pathinfo($originalName ?? $path, PATHINFO_EXTENSION));

        $rows = match ($extension) {
            'xlsx' => $this->xlsxRows($path),
            'csv', 'txt' => $this->csvRows($path),
            default => throw new InvalidArgumentException('Upload the scale as a .csv or .xlsx file.'),
        };

        return $this->interpret($rows);
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @return array{points: array<int, array{grade: string, step: int, amount: float}>, grades: array<int, string>, max_step: int}
     */
    public function interpret(array $rows): array
    {
        $rows = array_values(array_filter(
            array_map(fn (array $row): array => array_map(fn ($cell): string => trim((string) $cell), $row), $rows),
            fn (array $row): bool => implode('', $row) !== '',
        ));

        $steps = null;
        $points = [];
        $grades = [];

        foreach ($rows as $row) {
            $grade = $row[0] ?? '';
            $values = array_slice($row, 1);
            $filled = array_filter($values, fn (string $cell): bool => $cell !== '');

            if ($grade === '' || $filled === []) {
                continue;
            }

            if ($steps === null && $points === [] && $this->isHeader($values)) {
                $steps = $this->stepsFromHeader($values);

                continue;
            }

            if (in_array($grade, $grades, true)) {
                throw new InvalidArgumentException("Grade \"{$grade}\" appears more than once.");
            }

            $foundAmount = false;

            foreach ($values as $index => $cell) {
                $amount = $this->number($cell);

                if ($amount === null) {
                    continue;
                }

                $step = $steps[$index] ?? $index + 1;
                $points[] = ['grade' => $grade, 'step' => $step, 'amount' => $amount];
                $foundAmount = true;
            }

            if ($foundAmount) {
                $grades[] = $grade;
            }
        }

        if ($points === []) {
            throw new InvalidArgumentException('No grades were found. Put each grade in the first column and its step amounts in the columns after it.');
        }

        return [
            'points' => $points,
            'grades' => $grades,
            'max_step' => max(array_column($points, 'step')),
        ];
    }

    /** @param  array<int, string>  $values */
    private function isHeader(array $values): bool
    {
        $filled = array_values(array_filter($values, fn (string $cell): bool => $cell !== ''));

        $hasText = array_filter($filled, fn (string $cell): bool => $this->number($cell) === null) !== [];

        if ($hasText) {
            return true;
        }

        $numbers = array_map(fn (string $cell): float => (float) $this->number($cell), $filled);

        return $numbers === array_map('floatval', range(1, count($numbers)));
    }

    /**
     * @param  array<int, string>  $values
     * @return array<int, int> column index => step number
     */
    private function stepsFromHeader(array $values): array
    {
        $steps = [];

        foreach ($values as $index => $cell) {
            $steps[$index] = preg_match('/(\d+)/', $cell, $match) ? (int) $match[1] : $index + 1;
        }

        return $steps;
    }

    private function number(string $cell): ?float
    {
        $clean = preg_replace('/[^\d.\-]/', '', str_replace(',', '', $cell));

        if ($clean === '' || $clean === null || ! is_numeric($clean) || ! preg_match('/\d/', $cell)) {
            return null;
        }

        return (float) $clean;
    }

    /** @return array<int, array<int, string>> */
    private function csvRows(string $path): array
    {
        $content = file_get_contents($path);

        if ($content === false) {
            throw new InvalidArgumentException('The file could not be read.');
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $sample = implode("\n", array_slice($lines, 0, 5));
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $candidate): int => substr_count($sample, $candidate))->first();

        return array_map(fn (string $line): array => str_getcsv($line, $delimiter, '"', ''), $lines);
    }

    /** @return array<int, array<int, string>> */
    private function xlsxRows(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('The Excel file could not be opened.');
        }

        try {
            $sharedStrings = [];
            $stringsXml = $zip->getFromName('xl/sharedStrings.xml');

            if ($stringsXml !== false) {
                foreach ((new SimpleXMLElement($stringsXml))->si as $item) {
                    $sharedStrings[] = $this->xmlText($item);
                }
            }

            $sheetXml = $zip->getFromName($this->firstSheetPath($zip));

            if ($sheetXml === false) {
                throw new InvalidArgumentException('The Excel file has no worksheet.');
            }

            $rows = [];

            foreach ((new SimpleXMLElement($sheetXml))->sheetData->row as $row) {
                $cells = [];

                foreach ($row->c as $cell) {
                    $column = $this->columnIndex((string) $cell['r']);
                    $type = (string) $cell['t'];

                    $cells[$column] = match ($type) {
                        's' => $sharedStrings[(int) $cell->v] ?? '',
                        'inlineStr' => $this->xmlText($cell->is),
                        default => (string) $cell->v,
                    };
                }

                if ($cells !== []) {
                    $rows[] = array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private function firstSheetPath(ZipArchive $zip): string
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $relations = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbook === false || $relations === false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $workbookXml = new SimpleXMLElement($workbook);
        $sheet = $workbookXml->sheets->sheet[0] ?? null;
        $relationId = $sheet?->attributes('r', true)['id'] ?? null;

        foreach ((new SimpleXMLElement($relations))->Relationship as $relation) {
            if ((string) $relation['Id'] === (string) $relationId) {
                return 'xl/'.ltrim(str_replace('/xl/', '', (string) $relation['Target']), '/');
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function xmlText(SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }

        $text = '';

        foreach ($node->r as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    private function columnIndex(string $reference): int
    {
        $letters = preg_replace('/\d/', '', $reference);
        $index = 0;

        foreach (str_split(strtoupper($letters)) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }
}
