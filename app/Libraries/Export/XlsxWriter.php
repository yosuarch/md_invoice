<?php

declare(strict_types=1);

namespace App\Libraries\Export;

use RuntimeException;
use ZipArchive;

/**
 * Minimal streaming XLSX writer (Office Open XML, one sheet) built on ZipArchive; no extra library.
 * Rows go to a temporary sheet file as they come, so memory stays flat for large exports. Strings are inline
 * strings (never formulas), money / quantities / ids are numbers, dates are real Excel dates. The header row is
 * bold, frozen and has an auto filter.
 */
final class XlsxWriter implements ExportWriter
{
    /**
     * Style index per kind (cellXfs order in styles()).
     */
    private const STYLE = ['header' => 1, 'money' => 2, 'date' => 3, 'datetime' => 4, 'number' => 5];

    /**
     * @var resource|null
     */
    private $sheet;

    private string $sheetPath;

    private int $rowNo = 0;

    private int $columns = 0;

    /**
     * @var list<string>
     */
    private array $types = [];

    /**
     * @param string $path      Target .xlsx file.
     * @param string $sheetName Worksheet name (max 31 characters).
     */
    public function __construct(private readonly string $path, private readonly string $sheetName = 'Data')
    {
        $this->sheetPath = $path . '.sheet.xml';
        $handle          = fopen($this->sheetPath, 'wb');

        if ($handle === false) {
            throw new RuntimeException('Cannot open ' . $this->sheetPath);
        }

        $this->sheet = $handle;
    }

    /**
     * Column letters of a 0-based index (0 → A, 26 → AA).
     *
     * @param int $index Column index.
     *
     * @return string
     */
    public static function column(int $index): string
    {
        $name = '';

        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + (($n - 1) % 26)) . $name;
        }

        return $name;
    }

    /**
     * Excel serial number of a Y-m-d[ H:i:s] value, or null when it is not a date.
     *
     * @param string $value Date string.
     *
     * @return string|null
     */
    public static function serial(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', strlen($value) === 10 ? $value . ' 00:00:00' : $value, new \DateTimeZone('UTC'));

        if ($date === false) {
            return null;
        }

        $serial = $date->getTimestamp() / 86400 + 25569;

        return rtrim(rtrim(sprintf('%.6F', $serial), '0'), '.');
    }

    /**
     * Text safe for XML (escaped, characters XML does not allow removed).
     *
     * @param string $text Text.
     *
     * @return string
     */
    public static function xml(string $text): string
    {
        $text = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * @param list<string> $headers Column titles.
     * @param list<string> $types   Field types per column.
     *
     * @return void
     */
    public function begin(array $headers, array $types): void
    {
        $this->types   = $types;
        $this->columns = count($headers);

        fwrite($this->sheet, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . $this->colWidths($headers, $types)
            . '<sheetData>');

        $this->rowNo++;
        $cells = '';

        foreach ($headers as $i => $header) {
            $cells .= $this->stringCell($i, $header, self::STYLE['header']);
        }

        fwrite($this->sheet, '<row r="1">' . $cells . '</row>');
    }

    /**
     * @param list<string> $values Cells (numbers as dot decimals, dates as ISO strings).
     *
     * @return void
     */
    public function row(array $values): void
    {
        $this->rowNo++;
        $cells = '';

        foreach (array_values($values) as $i => $value) {
            $value = (string) $value;

            if ($value === '') {
                continue;
            }

            $type   = $this->types[$i] ?? 'text';
            $cells .= match (true) {
                in_array($type, ['money', 'qty', 'price', 'rate', 'int'], true) && is_numeric($value)
                    => $this->numberCell($i, $value, $type === 'money' ? self::STYLE['money'] : self::STYLE['number']),
                ($type === 'date' || $type === 'datetime') && ($serial = self::serial($value)) !== null
                    => $this->numberCell($i, $serial, self::STYLE[$type]),
                default => $this->stringCell($i, $value, 0),
            };
        }

        fwrite($this->sheet, '<row r="' . $this->rowNo . '">' . $cells . '</row>');
    }

    /**
     * Close the sheet and build the .xlsx package.
     *
     * @return void
     */
    public function finish(): void
    {
        $last = self::column(max(0, $this->columns - 1));
        fwrite($this->sheet, '</sheetData>'
            . ($this->columns > 0 ? '<autoFilter ref="A1:' . $last . max(1, $this->rowNo) . '"/>' : '')
            . '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>');
        fclose($this->sheet);
        $this->sheet = null;

        $zip = new ZipArchive();

        if ($zip->open($this->path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($this->sheetPath);

            throw new RuntimeException('Cannot create ' . $this->path);
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xml($this->safeSheetName()) . '" sheetId="1" r:id="rId1"/></sheets>'
            . ($this->columns > 0 ? '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'' . self::xml(str_replace("'", "''", $this->safeSheetName())) . '\'!$A$1:$' . $last . '$' . max(1, $this->rowNo) . '</definedName></definedNames>' : '')
            . '</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->addFile($this->sheetPath, 'xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($this->sheetPath);
    }

    /**
     * @return string
     */
    public function target(): string
    {
        return 'xlsx';
    }

    /**
     * @return string
     */
    public function contentType(): string
    {
        return 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    }

    /**
     * @return string
     */
    public function extension(): string
    {
        return 'xlsx';
    }

    /**
     * Inline string cell.
     *
     * @param int    $i     Column index.
     * @param string $value Text.
     * @param int    $style Style index.
     *
     * @return string
     */
    private function stringCell(int $i, string $value, int $style): string
    {
        $space = $value !== trim($value) || str_contains($value, "\n") ? ' xml:space="preserve"' : '';

        return '<c r="' . self::column($i) . $this->rowNo . '" t="inlineStr"' . ($style > 0 ? ' s="' . $style . '"' : '')
            . '><is><t' . $space . '>' . self::xml($value) . '</t></is></c>';
    }

    /**
     * Number cell.
     *
     * @param int    $i     Column index.
     * @param string $value Dot-decimal number.
     * @param int    $style Style index.
     *
     * @return string
     */
    private function numberCell(int $i, string $value, int $style): string
    {
        return '<c r="' . self::column($i) . $this->rowNo . '" s="' . $style . '"><v>' . $value . '</v></c>';
    }

    /**
     * Column widths from the header length and type.
     *
     * @param list<string> $headers Titles.
     * @param list<string> $types   Types.
     *
     * @return string
     */
    private function colWidths(array $headers, array $types): string
    {
        if ($headers === []) {
            return '';
        }

        $cols = '';

        foreach ($headers as $i => $header) {
            $min   = match ($types[$i] ?? 'text') {
                'money', 'price' => 16, 'date' => 11, 'datetime' => 16, 'qty', 'rate', 'int', 'bool' => 9, default => 18,
            };
            $width = min(50, max($min, mb_strlen($header) + 3));
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $width . '" customWidth="1"/>';
        }

        return '<cols>' . $cols . '</cols>';
    }

    /**
     * Worksheet name without the characters Excel forbids.
     *
     * @return string
     */
    private function safeSheetName(): string
    {
        $name = trim((string) preg_replace('/[\[\]:*?\/\\\\]/', ' ', $this->sheetName));

        return mb_substr($name === '' ? 'Data' : $name, 0, 31);
    }

    /**
     * styles.xml: 0 default, 1 bold header, 2 money #,##0.00, 3 date, 4 date + time, 5 general number.
     *
     * @return string
     */
    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy hh:mm"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFEAF5F0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="6">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
