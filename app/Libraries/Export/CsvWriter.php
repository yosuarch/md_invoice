<?php

declare(strict_types=1);

namespace App\Libraries\Export;

use RuntimeException;

/**
 * CSV for Excel with Indonesian settings: UTF-8 with BOM, semicolon separated. Cells starting with = + - @ (and tab /
 * carriage return) that are not numbers get a leading ' so Excel never runs them as formulas.
 */
final class CsvWriter implements ExportWriter
{
    /**
     * @var resource
     */
    private $handle;

    /**
     * @param string $path File to write ('php://temp' for an in-memory file).
     */
    public function __construct(string $path)
    {
        $handle = fopen($path, 'w+b');

        if ($handle === false) {
            throw new RuntimeException('Cannot open ' . $path);
        }

        $this->handle = $handle;
        fwrite($this->handle, "\xEF\xBB\xBF");
    }

    /**
     * Whole CSV file as a string (used by the fixed reports).
     *
     * @param list<string>                $header Column titles.
     * @param list<list<string|int|null>> $rows   Data rows.
     *
     * @return string
     */
    public static function toString(array $header, array $rows): string
    {
        $writer = new self('php://temp');
        $writer->row($header);

        foreach ($rows as $row) {
            $writer->row($row);
        }

        return $writer->contents();
    }

    /**
     * Formula-safe cell text.
     *
     * @param mixed $cell Value.
     *
     * @return string
     */
    public static function cell(mixed $cell): string
    {
        $cell = (string) ($cell ?? '');

        return preg_match('/^[=+\-@\t\r]/', $cell) === 1 && ! is_numeric(str_replace(',', '.', $cell)) ? "'" . $cell : $cell;
    }

    /**
     * @param list<string> $headers Column titles.
     * @param list<string> $types   Unused for CSV.
     *
     * @return void
     */
    public function begin(array $headers, array $types): void
    {
        $this->row($headers);
    }

    /**
     * @param list<string|int|null> $values Cells.
     *
     * @return void
     */
    public function row(array $values): void
    {
        fputcsv($this->handle, array_map(self::cell(...), $values), ';', '"', '');
    }

    /**
     * @return void
     */
    public function finish(): void
    {
        fclose($this->handle);
    }

    /**
     * Read the whole file back and close it (in-memory use).
     *
     * @return string
     */
    public function contents(): string
    {
        rewind($this->handle);
        $body = (string) stream_get_contents($this->handle);
        fclose($this->handle);

        return $body;
    }

    /**
     * @return string
     */
    public function target(): string
    {
        return 'csv';
    }

    /**
     * @return string
     */
    public function contentType(): string
    {
        return 'text/csv; charset=UTF-8';
    }

    /**
     * @return string
     */
    public function extension(): string
    {
        return 'csv';
    }
}
