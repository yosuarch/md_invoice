<?php

declare(strict_types=1);

use App\Libraries\Export\CsvWriter;
use App\Models\ExportTemplateModel;
use App\Models\ProposalModel;
use App\Services\AccessScope;
use App\Services\ExportService;
use App\Services\ProposalService;
use App\Services\ValidationFailed;
use Tests\Support\AppTestCase;

/**
 * Data export on real data: record scope, soft deletes, permissions per field / dataset, audit row, templates.
 *
 * @internal
 */
final class ExportsTest extends AppTestCase
{
    /**
     * Export service of a user with the permissions of their groups.
     *
     * @param int $userId User.
     *
     * @return ExportService
     */
    private function serviceFor(int $userId): ExportService
    {
        $user = auth()->getProvider()->findById($userId);

        return new ExportService(static fn (string $p): bool => $user->can($p), new AccessScope($userId));
    }

    /**
     * Run an export into a CSV string (readable).
     *
     * @param ExportService        $service Service.
     * @param array<string, mixed> $input   Request.
     *
     * @return string
     */
    private function csv(ExportService $service, array $input): string
    {
        $path = WRITEPATH . 'cache/test-export-' . bin2hex(random_bytes(4)) . '.csv';
        $service->write($service->validate($input + ['format' => 'csv']), new CsvWriter($path));
        $body = (string) file_get_contents($path);
        unlink($path);

        return $body;
    }

    public function testSalesExportsOnlyTheirSchools(): void
    {
        $admin   = $this->createUser('app_admin');
        $sales   = $this->createUser('sales');
        $product = $this->createProduct();
        $mine    = $this->createCustomer(['cl_organization_name' => 'export own school']);
        $school  = $this->createCustomer(['cl_organization_name' => 'export other school']);
        $repId   = (new AccessScope($sales))->ensureRep();
        db_connect()->table('customer_sales_rep')->insert(['customer_id' => $mine, 'sales_rep_id' => $repId, 'created_at' => date('Y-m-d H:i:s')]);

        $own   = $this->issuedInvoice($mine, [['product_id' => $product, 'quantity' => '2', 'unit_price' => '50000']], $admin);
        $other = $this->issuedInvoice($school, [['product_id' => $product, 'quantity' => '3', 'unit_price' => '70000']], $admin);
        $input = ['dataset' => 'invoice_lines', 'fields' => ['invoice.invoice_number', 'school.school_name', 'quantity', 'line_total']];

        $all = $this->serviceFor($admin);
        $this->assertSame(2, $all->count($all->validate($input)));

        $service = $this->serviceFor($sales);
        $this->assertSame(1, $service->count($service->validate($input)));
        $csv = $this->csv($service, $input);
        $this->assertStringContainsString($own['invoice_number'], $csv);
        $this->assertStringContainsString('EXPORT OWN SCHOOL', $csv);
        $this->assertStringNotContainsString($other['invoice_number'], $csv);
        $this->assertStringContainsString('100000,00', $csv, 'line total with a decimal comma');

        // Sales has no payments / purchasing datasets and no raw mode.
        $this->assertNull($service->dataset('payments'));
        $this->assertNull($service->dataset('purchase_orders'));
        $this->expectException(ValidationFailed::class);
        $service->validate($input + ['mode' => 'raw']);
    }

    public function testCostFieldsNeedCostsView(): void
    {
        $finance = $this->serviceFor($this->createUser('finance'));
        $sales   = $this->serviceFor($this->createUser('sales'));

        $this->assertArrayHasKey('cost_price', $finance->fields($finance->dataset('products')));
        $this->assertArrayNotHasKey('cost_price', $sales->fields($sales->dataset('products')));
        $this->assertArrayNotHasKey('min_price', $finance->fields($finance->dataset('products')), 'minimum price needs products.manage');

        try {
            $sales->validate(['dataset' => 'products', 'fields' => ['sku', 'cost_price']]);
            $this->fail('cost field accepted');
        } catch (ValidationFailed $e) {
            $this->assertArrayHasKey('fields', $e->errors);
        }
    }

    public function testSoftDeletedRowsAreLeftOutAndFiltersApply(): void
    {
        $admin    = $this->createUser('app_admin');
        $customer = $this->createCustomer(['cl_organization_name' => 'soft delete school']);
        $product  = $this->createProduct();
        $items    = [['product_id' => $product, 'quantity' => '1', 'unit_price' => '1000']];
        $mine     = ['school.school_name' => ['q' => 'soft delete school']]; // the class shares one database
        $keep     = (new ProposalService())->create(['customer_id' => $customer, 'cpl_proposal_title' => 'keep me'], $items, $admin);
        $gone     = (new ProposalService())->create(['customer_id' => $customer, 'cpl_proposal_title' => 'delete me'], $items, $admin);
        (new ProposalModel())->delete($gone);

        $service = $this->serviceFor($admin);
        $spec    = $service->validate(['dataset' => 'proposals', 'fields' => ['proposal_title', 'proposal_status'], 'filters' => $mine + ['school.npsn' => []]]);
        $rows    = $service->preview($spec)['rows'];
        $this->assertSame([['KEEP ME', code_label('proposalStatus', 'DRAFT')]], $rows);

        $lines = $service->validate(['dataset' => 'proposal_lines', 'fields' => ['proposal.proposal_title'], 'filters' => $mine]);
        $this->assertSame(1, $service->count($lines), 'lines of a deleted proposal are left out');

        $filtered = $service->validate(['dataset' => 'proposals', 'fields' => ['proposal_title'], 'filters' => ['proposal_title' => ['q' => 'nothing like this']]]);
        $this->assertSame(0, $service->count($filtered));
        $this->assertGreaterThan(0, $keep);
    }

    public function testExportIsAudited(): void
    {
        $admin = $this->createUser('app_admin');
        $this->createCustomer(['cl_organization_name' => 'audited school']);
        $service = $this->serviceFor($admin);

        $before = db_connect()->table('audit_log')->where('table_name', 'data_export')->countAllResults();
        $csv    = $this->csv($service, ['dataset' => 'schools', 'fields' => ['school_name', 'npsn'], 'filters' => ['school_name' => ['q' => 'audited']]]);
        $this->assertStringContainsString('AUDITED SCHOOL', $csv);

        $row = db_connect()->table('audit_log')->where('table_name', 'data_export')->orderBy('id', 'DESC')->get()->getRowArray();
        $this->assertSame($before + 1, db_connect()->table('audit_log')->where('table_name', 'data_export')->countAllResults());
        $values = json_decode((string) $row['new_values'], true);
        $this->assertSame('schools', $values['dataset']);
        $this->assertSame('school_name,npsn', $values['fields']);
        $this->assertSame(1, (int) $values['rows']);
    }

    public function testTooManyRowsIsRefused(): void
    {
        $admin = $this->createUser('app_admin');
        $this->createCustomer();
        $this->createCustomer();

        $config          = clone config('Exports');
        $config->maxRows = 1;
        $user            = auth()->getProvider()->findById($admin);
        $service         = new ExportService(static fn (string $p): bool => $user->can($p), new AccessScope($admin), $config);

        $this->expectException(RuntimeException::class);
        $service->write($service->validate(['dataset' => 'schools', 'fields' => ['school_name']]), new CsvWriter('php://temp'));
    }

    public function testTemplatesAreOwnOrShared(): void
    {
        $alice = $this->createUser('finance');
        $bob   = $this->createUser('finance');
        $model = new ExportTemplateModel();
        $base  = ['dataset' => 'invoices', 'fields' => json_encode(['invoice_number']), 'format' => 'xlsx', 'mode' => 'readable'];

        $private = $model->insert($base + ['name' => 'Alice Private', 'is_shared' => 0, 'created_by' => $alice]);
        $shared  = $model->insert($base + ['name' => 'Alice Shared', 'is_shared' => 1, 'created_by' => $alice]);
        $this->assertNotFalse($private, json_encode($model->errors()));

        $this->assertSame('alice private', $model->find($private)['name'], 'names stored lower case');
        $this->assertEqualsCanonicalizing([$private, $shared], array_map('intval', array_column($model->visibleTo($alice), 'id')));
        $this->assertSame([$shared], array_map('intval', array_column($model->visibleTo($bob), 'id')));
        $this->assertSame([], $model->visibleTo($bob, ['schools']), 'only datasets the user may export');
        $this->assertSame(['invoice_number'], ExportTemplateModel::decode($model->find($shared))['fields']);
    }
}
