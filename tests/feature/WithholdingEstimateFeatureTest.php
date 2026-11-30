<?php

declare(strict_types=1);

use App\Models\InvoiceModel;
use App\Models\ProposalItemModel;
use App\Models\ProposalModel;
use App\Models\TaxRateModel;
use App\Services\CalcPreview;
use App\Services\DocumentTotals;
use App\Services\WithholdingEstimate;
use Tests\Support\AppTestCase;

/**
 * Estimated treasurer withholding on proposals (same rules as the invoice stores when issued), the live form
 * preview, and a tax formula on a tax code flowing from the product into the document lines.
 *
 * @internal
 */
final class WithholdingEstimateFeatureTest extends AppTestCase
{
    private int $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->createUser('app_admin');
    }

    public function testProposalEstimateMatchesTheIssuedInvoice(): void
    {
        $customer = $this->createCustomer(['school_status' => 'PUBLIC']);
        $product  = $this->createProduct('GOODS', '1000000');
        $items    = [['product_id' => $product, 'quantity' => '5', 'unit_price' => '1000000']];

        $invoice  = $this->issuedInvoice($customer, $items, $this->admin, 'APBD');
        $proposal = (new ProposalModel())->withDetails()->find((int) $invoice['proposal_id']);
        $estimate = (new WithholdingEstimate())->forProposal($proposal, (new ProposalItemModel())->forProposal((int) $proposal['id']));

        $this->assertSame((string) $invoice['withholding_total'], $estimate['total']);
        $this->assertContains('PPH22', array_column($estimate['rows'], 'tax_kind'));
        $this->assertSame(bcsub((string) $proposal['grand_total'], $estimate['total'], 2), $estimate['net']);
    }

    public function testBosFundsHaveNoPph22AndServicesHavePph23(): void
    {
        $customer = $this->createCustomer(['school_status' => 'PUBLIC']);
        $goods    = $this->createProduct('GOODS', '1000000');
        $service  = $this->createProduct('SERVICE', '1000000');
        $id       = $this->approvedProposal($customer, [
            ['product_id' => $goods, 'quantity' => '3', 'unit_price' => '1000000'],
            ['product_id' => $service, 'quantity' => '1', 'unit_price' => '1000000'],
        ], $this->admin, 'BOSP');
        $proposal = (new ProposalModel())->withDetails()->find($id);
        $kinds    = array_column((new WithholdingEstimate())->forProposal($proposal, (new ProposalItemModel())->forProposal($id))['rows'], 'tax_kind');

        $this->assertNotContains('PPH22', $kinds);
        $this->assertContains('PPH23', $kinds);
    }

    public function testLivePreviewReturnsTheEstimate(): void
    {
        $customer = $this->createCustomer(['school_status' => 'PUBLIC']);
        $product  = $this->createProduct('GOODS', '1000000');
        $code     = (string) (new TaxRateModel())->currentFor('PPN')['code'];
        $result   = CalcPreview::lines([
            ['product_id' => $product, 'item_type' => 'GOODS', 'quantity' => '5', 'unit_price' => '1000000', 'discount_amount' => '0', 'tax_code' => $code, 'orig_tax_code' => $code, 'tax_rate' => '11'],
        ], '', date('Y-m-d'), null, ['customer_id' => $customer, 'funding_source_id' => 0]);

        $this->assertNotNull($result['withholding']);
        $this->assertNotSame([], $result['withholding']['rows']);

        $none = CalcPreview::lines([['product_id' => $product, 'quantity' => '1', 'unit_price' => '1000', 'tax_rate' => '11', 'tax_code' => $code, 'orig_tax_code' => $code]], '', date('Y-m-d'));
        $this->assertNull($none['withholding']);
    }

    public function testTaxFormulaIsCopiedToTheLines(): void
    {
        $taxes = new TaxRateModel();
        $ppn   = $taxes->currentFor('PPN');
        $taxes->update((int) $ppn['id'], ['id' => (int) $ppn['id'], 'formula' => 'BASE * rate / 200']);
        $this->assertSame('base * rate / 200', $taxes->find((int) $ppn['id'])['formula']); // normalised

        $customer = $this->createCustomer();
        $product  = $this->createProduct('GOODS', '1000000');
        $id       = $this->approvedProposal($customer, [['product_id' => $product, 'quantity' => '1', 'unit_price' => '1000000']], $this->admin);
        $line     = (new ProposalItemModel())->forProposal($id)[0];

        $this->assertSame('base * rate / 200', $line['tax_formula']);
        $this->assertSame(DocumentTotals::taxOf('1000000.00', '1000000.00', (string) $ppn['rate'], 'base * rate / 200', new \App\Services\CalcSettings()), (string) $line['tax_amount']);

        $invoiceId = (new \App\Services\InvoiceService())->createFromProposal($id, $this->admin);
        $this->assertSame('base * rate / 200', (new \App\Models\InvoiceItemModel())->forInvoice($invoiceId)[0]['tax_formula']);
        $this->assertSame((string) $line['tax_amount'], (string) (new InvoiceModel())->find($invoiceId)['tax_total']);
    }

    public function testInvalidFormulaIsRejected(): void
    {
        $this->assertNotSame([], TaxRateModel::formulaErrors(['formula' => 'base + 1000', 'rate' => '11']));
    }
}
