<?php

namespace Siren\Core\Service\Services;

/**
 * Writes CSV text that is safe to open in a spreadsheet.
 *
 * Every CSV the product produces goes through this class. A spreadsheet runs a
 * cell as a formula when it starts with `=`, `+`, `-` or `@`, and some also
 * do so after a leading tab or carriage return. Names, emails and notes come
 * from people outside the organization, so a cell such as
 * `=HYPERLINK("http://evil","x")` would run on the computer of whoever opens
 * the export. A text cell that starts with one of those characters is
 * prefixed with a single quote, which makes the spreadsheet show it as text.
 *
 * Numbers stay readable. A cell given as an int or a float is written as it
 * is, and so is a string that holds nothing but a plain number, such as
 * `-12.50` or `+15551234567`. A plain number cannot carry a formula, and a
 * negative payout value with a quote in front of it would not add up in a
 * spreadsheet.
 */
class CsvWriter
{
    /** Characters that make a spreadsheet read the cell as a formula. */
    private const FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * @param array<int, array<int, mixed>> $rows
     * @return string The rows joined by newlines, with no trailing newline.
     */
    public function rows(array $rows): string
    {
        return implode("\n", array_map(fn(array $row): string => $this->row($row), $rows));
    }

    /**
     * @param array<int, mixed> $row
     */
    public function row(array $row): string
    {
        return implode(',', array_map(fn($cell): string => $this->cell($cell), $row));
    }

    /**
     * Formats one cell: neutralizes a formula, then quotes where CSV needs it.
     *
     * @param mixed $value
     */
    public function cell($value): string
    {
        $text = $this->neutralize($value);

        if (preg_match('/[,"\n\r\t]/', $text) || $text !== trim($text, ' ')) {
            return '"' . str_replace('"', '""', $text) . '"';
        }

        return $text;
    }

    /**
     * Returns the cell as text that a spreadsheet will not run as a formula.
     *
     * @param mixed $value
     */
    public function neutralize($value): string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $text = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';

        if ($text === '' || $this->isPlainNumber($text)) {
            return $text;
        }

        if (in_array($text[0], self::FORMULA_TRIGGERS, true)) {
            return "'" . $text;
        }

        return $text;
    }

    private function isPlainNumber(string $text): bool
    {
        return preg_match('/^[+-]?\d+(\.\d+)?$/', $text) === 1;
    }
}
