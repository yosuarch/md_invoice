<?php

declare(strict_types=1);

use App\Exports\Dataset;
use App\Exports\ValueFormatter;
use App\Libraries\Export\CsvWriter;
use App\Libraries\Export\XlsxWriter;
use App\Services\ExportService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Data export: value formatting, CSV / XLSX writers, filter normalisation, join planning and the dataset registry.
 *
 * @internal
 */
final class ExportLogicTest extends CIUnitTestCase
{
    /**
     * Every dataset of Config\Exports.
     *
     * @return list<Dataset>
     */
    private function datasets(): array
    {
        $list = [];

        foreach (config('Exports')->groups as $classes) {
            foreach ($classes as $class) {
                $list[] = new $class();
            }
        }

        return $list;
    }

    public function testNumbersPerTypeAndTarget(): void
    {
        $this->assertSame('1234,50', ValueFormatter::format('money', '1234.5', 'readable', 'csv'));
        $this->assertSame('1.234.567,00', ValueFormatter::format('money', '1234567.00', 'readable', 'html'));
        $this->assertSame('-1.000,25', ValueFormatter::format('money', '-1000.25', 'readable', 'html'));
        $this->assertSame('1234567.00', ValueFormatter::format('money', '1234567.00', 'readable', 'xlsx'));
        $this->assertSame('171171,1712', ValueFormatter::format('price', '171171.171200', 'readable', 'csv'));
        $this->assertSame('100000,00', ValueFormatter::format('price', '100000.000000', 'readable', 'csv'));
        $this->assertSame('10', ValueFormatter::format('qty', '10.000', 'readable', 'csv'));
        $this->assertSame('2,5', ValueFormatter::format('qty', '2.500', 'readable', 'csv'));
        $this->assertSame('11', ValueFormatter::format('rate', '11.00', 'readable', 'csv'));
        $this->assertSame('10', ValueFormatter::format('qty', '10.000', 'raw', 'csv'), 'raw keeps the value, without padding zeros');
        $this->assertSame('1234.50', ValueFormatter::format('money', '1234.5', 'raw', 'csv'));
        $this->assertSame('', ValueFormatter::format('money', null, 'readable', 'csv'));
        $this->assertSame('7', ValueFormatter::format('int', '7', 'readable', 'html'));
    }

    public function testTextDatesAndLabels(): void
    {
        $this->assertSame('15/11/2026', ValueFormatter::format('date', '2026-11-15', 'readable', 'csv'));
        $this->assertSame('15/11/2026 08:30', ValueFormatter::format('datetime', '2026-11-15 08:30:00', 'readable', 'html'));
        $this->assertSame('2026-11-15', ValueFormatter::format('date', '2026-11-15', 'readable', 'xlsx'));
        $this->assertSame('2026-11-15', ValueFormatter::format('date', '2026-11-15', 'raw', 'csv'));
        $this->assertSame('SD NEGERI 1', ValueFormatter::format('name', 'sd negeri 1', 'readable', 'csv'));
        $this->assertSame('sd negeri 1', ValueFormatter::format('name', 'sd negeri 1', 'raw', 'csv'));
        $this->assertSame(lang('App.yes'), ValueFormatter::format('bool', '1', 'readable', 'csv'));
        $this->assertSame('0', ValueFormatter::format('bool', '0', 'raw', 'csv'));
        $this->assertSame(code_label('invoiceStatus', 'PAID'), ValueFormatter::format('code:invoiceStatus', 'PAID', 'readable', 'csv'));
        $this->assertSame('PAID', ValueFormatter::format('code:invoiceStatus', 'PAID', 'raw', 'csv'));
        $this->assertSame(lang('App.service'), ValueFormatter::format('itemType', 'SERVICE', 'readable', 'csv'));
    }

    public function testCsvIsFormulaSafe(): void
    {
        $this->assertSame("'=HYPERLINK(1)", CsvWriter::cell('=HYPERLINK(1)'));
        $this->assertSame("'@cmd", CsvWriter::cell('@cmd'));
        $this->assertSame('-1000,50', CsvWriter::cell('-1000,50'), 'negative numbers stay numbers');
        $this->assertSame('a=b', CsvWriter::cell('a=b'));

        $csv = CsvWriter::toString(['A', 'B'], [['x;y', '=1+1']]);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("\"x;y\";'=1+1", $csv);
    }

    public function testXlsxHelpers(): void
    {
        $this->assertSame('A', XlsxWriter::column(0));
        $this->assertSame('Z', XlsxWriter::column(25));
        $this->assertSame('AA', XlsxWriter::column(26));
        $this->assertSame('ZZ', XlsxWriter::column(701));
        $this->assertSame('AAA', XlsxWriter::column(702));
        $this->assertSame('46341', XlsxWriter::serial('2026-11-15'));
        $this->assertSame('46341.5', XlsxWriter::serial('2026-11-15 12:00:00'));
        $this->assertNull(XlsxWriter::serial('not a date'));
        $this->assertSame('a &amp; b', XlsxWriter::xml("a & b\x01"));
    }

    public function testXlsxFileIsValid(): void
    {
        $path   = WRITEPATH . 'cache/test-export-' . bin2hex(random_bytes(4)) . '.xlsx';
        $writer = new XlsxWriter($path, 'Invoice lines');
        $writer->begin(['Name', 'Amount', 'Date'], ['name', 'money', 'date']);
        $writer->row(['=SUM(A1)', '1500.25', '2026-11-15']);
        $writer->row(['', '', '']);
        $writer->finish();

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true);

        foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'] as $part) {
            $xml = $zip->getFromName($part);
            $this->assertIsString($xml, $part);
            $this->assertTrue((new DOMDocument())->loadXML($xml), $part . ' is well-formed');
        }

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        $this->assertStringContainsString('<c r="A2" t="inlineStr"><is><t>=SUM(A1)</t></is></c>', $sheet, 'text never becomes a formula');
        $this->assertStringContainsString('<c r="B2" s="2"><v>1500.25</v></c>', $sheet);
        $this->assertStringContainsString('<c r="C2" s="3"><v>46341</v></c>', $sheet);
        $this->assertStringContainsString('<row r="3"></row>', $sheet);
        $this->assertFileDoesNotExist($path . '.sheet.xml');
    }

    public function testFilterNormalisation(): void
    {
        $date  = ['type' => 'date', 'options' => []];
        $money = ['type' => 'money', 'options' => []];
        $code  = ['type' => 'code:invoiceStatus', 'options' => ['PAID', 'ISSUED']];
        $text  = ['type' => 'name', 'options' => []];

        $this->assertSame(['from' => '2026-01-01', 'to' => '2026-02-01'], ExportService::normaliseFilter($date, ['from' => '2026-02-01', 'to' => '2026-01-01']));
        $this->assertNull(ExportService::normaliseFilter($date, ['from' => '', 'to' => '']));
        $this->assertFalse(ExportService::normaliseFilter($date, ['from' => '01/02/2026']));
        $this->assertSame(['min' => '1000.5'], ExportService::normaliseFilter($money, ['min' => '1000,5']));
        $this->assertFalse(ExportService::normaliseFilter($money, ['max' => 'abc']));
        $this->assertSame(['in' => ['PAID']], ExportService::normaliseFilter($code, ['in' => ['PAID', 'DROP TABLE']]));
        $this->assertNull(ExportService::normaliseFilter($code, ['in' => ['NOPE']]));
        $this->assertSame(['is' => '1'], ExportService::normaliseFilter(['type' => 'bool', 'options' => []], ['is' => '1']));
        $this->assertFalse(ExportService::normaliseFilter(['type' => 'bool', 'options' => []], ['is' => 'yes']));
        $this->assertSame(['q' => 'manado'], ExportService::normaliseFilter($text, ['q' => ' manado ']));
        $this->assertFalse(ExportService::normaliseFilter($text, ['q' => str_repeat('x', 101)]));
    }

    public function testFilterSqlUsesBindings(): void
    {
        [$sql, $binds] = ExportService::filterSql(['expr' => 'b.created_at', 'type' => 'datetime'], ['from' => '2026-11-01', 'to' => '2026-11-30']);
        $this->assertSame('((b.created_at) >= ? AND (b.created_at) < ?)', $sql);
        $this->assertSame(['2026-11-01 00:00:00', '2026-12-01 00:00:00'], $binds);

        [$sql, $binds] = ExportService::filterSql(['expr' => 'b.status', 'type' => 'code:x'], ['in' => ['A', 'B']]);
        $this->assertSame('((b.status) IN (?, ?))', $sql);
        $this->assertSame(['A', 'B'], $binds);

        [$sql, $binds] = ExportService::filterSql(['expr' => 'c.name', 'type' => 'name'], ['q' => "50%_o'k!"]);
        $this->assertSame("((c.name) LIKE ? ESCAPE '!')", $sql);
        $this->assertSame(["%50!%!_o'k!!%"], $binds);
    }

    public function testJoinsFollowTheParentChain(): void
    {
        $lines = new App\Exports\Datasets\InvoiceLines();

        $this->assertSame([], ExportService::joinsFor($lines, ['item_title', 'quantity']));
        $this->assertSame(['invoice', 'school'], ExportService::joinsFor($lines, ['school.npsn']));
        $this->assertSame(['invoice', 'school', 'proposal'], ExportService::joinsFor($lines, ['proposal.proposal_number', 'school.npsn', 'invoice.issue_date']));
    }

    public function testDatasetRegistryIsConsistent(): void
    {
        $en   = include APPPATH . 'Language/en/Exports.php';
        $id   = include APPPATH . 'Language/id/Exports.php';
        $keys = [];

        $this->assertSame(array_keys($en), array_keys($id), 'same keys in both languages (order too)');

        foreach ($this->datasets() as $dataset) {
            $key = $dataset->key();
            $this->assertNotContains($key, $keys, "dataset key {$key} is unique");
            $keys[] = $key;

            $this->assertArrayHasKey('ds_' . $key, $en);
            $this->assertArrayHasKey('dsText_' . $key, $en);
            $this->assertNotSame([], $dataset->anyOf(), $key);
            $this->assertNotSame([], $dataset->defaultFields(), "{$key} has default fields");

            $seen = [];

            foreach ($dataset->relations() as $rel => $relation) {
                $this->assertArrayHasKey('rel_' . $rel, $en);
                $this->assertTrue($relation['parent'] === null || isset($seen[$relation['parent']]), "{$key}.{$rel}: parent declared first");
                $seen[$rel] = true;
            }

            foreach ($dataset->fields() as $field) {
                $this->assertArrayHasKey(substr($field['label'], strlen('Exports.')), $en, "{$key}: label of {$field['key']}");
                $this->assertTrue($field['rel'] === null || isset($seen[$field['rel']]), "{$key}: relation of {$field['key']}");
                $this->assertStringNotContainsString('?', $field['expr'], 'no bind markers in expressions');

                if (str_starts_with($field['type'], 'code:') && $field['filter']) {
                    $this->assertNotSame([], $field['options'], "{$key}: code filter {$field['key']} lists its codes");
                }
            }

            if ($dataset->dateField() !== null) {
                $this->assertArrayHasKey($dataset->dateField(), $dataset->fields(), "{$key}: date field");
            }
        }
    }
}
