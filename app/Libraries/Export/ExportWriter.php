<?php

declare(strict_types=1);

namespace App\Libraries\Export;

/**
 * Streaming file writer for data exports (CsvWriter, XlsxWriter).
 */
interface ExportWriter
{
    /**
     * Start the file with the header row.
     *
     * @param list<string> $headers Column titles.
     * @param list<string> $types   Field types per column (App\Exports\Dataset).
     *
     * @return void
     */
    public function begin(array $headers, array $types): void;

    /**
     * Append one data row (values formatted by ValueFormatter for this writer's target).
     *
     * @param list<string> $values Cells.
     *
     * @return void
     */
    public function row(array $values): void;

    /**
     * Finish the file.
     *
     * @return void
     */
    public function finish(): void;

    /**
     * ValueFormatter target (csv / xlsx).
     *
     * @return string
     */
    public function target(): string;

    /**
     * MIME type of the file.
     *
     * @return string
     */
    public function contentType(): string;

    /**
     * File extension without dot.
     *
     * @return string
     */
    public function extension(): string;
}
