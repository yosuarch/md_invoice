<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Pdf;
use App\Models\GoodsReceiptModel;
use App\Models\ProposalModel;
use App\Models\PurchaseOrderItemModel;
use App\Models\PurchaseOrderModel;
use App\Models\TaxRateModel;
use App\Models\VendorModel;
use App\Services\PurchaseOrderService;
use App\Services\ValidationFailed;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * Purchase orders to vendors (purchases.view / purchases.manage / purchases.receive): list, draft form,
 * send, cancel, goods receipt, PDF, and drafts from an approved proposal. Cost data is internal.
 */
class PurchaseOrders extends BaseController
{
    private PurchaseOrderModel $model;
    private PurchaseOrderService $service;

    public function __construct()
    {
        $this->model   = new PurchaseOrderModel();
        $this->service = new PurchaseOrderService();
    }

    /**
     * List with filters.
     *
     * @return string
     */
    public function index(): string
    {
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => (string) $this->request->getGet('status'),
            'vendor' => (string) (int) $this->request->getGet('vendor') ?: '',
        ];

        return view('purchase_orders/index', [
            'orders'  => $this->model->search($filters)->paginate(20),
            'pager'   => $this->model->pager,
            'filters' => $filters,
            'vendors' => (new VendorModel())->activeOptions((int) $filters['vendor'] ?: null),
        ]);
    }

    /**
     * PO page: header, lines with received quantities, receipts, actions.
     *
     * @param int $id PO id.
     *
     * @return string
     */
    public function show(int $id): string
    {
        $po = $this->find($id);

        $company = (string) ((new \App\Models\CompanyProfileModel())->getProfile()['company_name'] ?? '');

        return view('purchase_orders/show', [
            'po'       => $po,
            'contract' => ! empty($po['contract_id']) ? (new \App\Models\ContractModel())->find((int) $po['contract_id']) : null,
            'items'    => (new PurchaseOrderItemModel())->forOrder($id),
            'receipts' => (new GoodsReceiptModel())->forOrder($id),
            'whatsapp' => $po['status'] !== 'DRAFT' && $po['status'] !== 'CANCELLED' ? PurchaseOrderService::whatsappUrl($po, $company) : null,
        ]);
    }

    /**
     * New draft form (?vendor=ID preselects the vendor).
     *
     * @return string
     */
    public function new(): string
    {
        return $this->form(['vendor_id' => (int) $this->request->getGet('vendor') ?: '', 'ship_to' => 'STORE'], []);
    }

    /**
     * Store a new draft.
     *
     * @return RedirectResponse
     */
    public function create(): RedirectResponse
    {
        try {
            $id = $this->service->create($this->header(), $this->postedItems(), $this->userId());
        } catch (ValidationFailed $e) {
            return $this->backWithErrors($e->errors);
        } catch (Throwable $e) {
            return $this->failed($e, 'Purchase order create');
        }

        return redirect()->to('purchase-orders/' . $id)->with('message', lang('Purchases.created'));
    }

    /**
     * Edit a draft.
     *
     * @param int $id PO id.
     *
     * @return RedirectResponse|string
     */
    public function edit(int $id): RedirectResponse|string
    {
        $po = $this->find($id);

        if ($po['status'] !== 'DRAFT') {
            return redirect()->to('purchase-orders/' . $id)->with('error', lang('Purchases.lockedNotDraft'));
        }

        return $this->form($po, (new PurchaseOrderItemModel())->forOrder($id));
    }

    /**
     * Update a draft.
     *
     * @param int $id PO id.
     *
     * @return RedirectResponse
     */
    public function update(int $id): RedirectResponse
    {
        $this->find($id);

        try {
            $this->service->update($id, $this->header(), $this->postedItems());
        } catch (ValidationFailed $e) {
            return $this->backWithErrors($e->errors);
        } catch (RuntimeException $e) {
            return redirect()->to('purchase-orders/' . $id)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Purchase order update');
        }

        return redirect()->to('purchase-orders/' . $id)->with('message', lang('Purchases.updated'));
    }

    /**
     * Delete a draft.
     *
     * @param int $id PO id.
     *
     * @return RedirectResponse
     */
    public function delete(int $id): RedirectResponse
    {
        $this->find($id);

        return $this->run(fn () => $this->service->deleteDraft($id), 'purchase-orders', lang('Purchases.deleted'), $id);
    }

    /**
     * Send a draft (PO number assigned; update_costs=0 keeps the product sources' costs unchanged).
     *
     * @param int $id PO id.
     *
     * @return RedirectResponse
     */
    public function send(int $id): RedirectResponse
    {
        $this->find($id);
        $number = null;

        $response = $this->run(function () use ($id, &$number): void {
            $number = $this->service->send($id, $this->userId(), (string) $this->request->getPost('update_costs') !== '0');
        }, 'purchase-orders/' . $id, '', $id);

        return $number !== null ? $response->with('message', lang('Purchases.sent', [$number])) : $response;
    }

    /**
     * Record the vendor's confirmation (confirmed_by_name, confirmed_date = promised delivery date, vendor_reference).
     *
     * @param int $id PO id.
     *
     * @return RedirectResponse
     */
    public function confirm(int $id): RedirectResponse
    {
        $this->find($id);

        return $this->run(fn () => $this->service->confirm($id, $this->postFields(['confirmed_by_name', 'confirmed_date', 'vendor_reference']), $this->userId()),
            'purchase-orders/' . $id, lang('Purchases.confirmed'), $id);
    }

    /**
     * Cancel a sent PO (reason required).
     *
     * @param int $id PO id.
     *
     * @return RedirectResponse
     */
    public function cancel(int $id): RedirectResponse
    {
        $this->find($id);

        return $this->run(fn () => $this->service->cancel($id, (string) $this->request->getPost('reason'), $this->userId()), 'purchase-orders/' . $id, lang('Purchases.cancelled'), $id);
    }

    /**
     * Record goods received (qty[line id], received_on, received_by_name, note).
     *
     * @param int $id PO id.
     *
     * @return RedirectResponse
     */
    public function receive(int $id): RedirectResponse
    {
        $this->find($id);
        $qty = $this->request->getPost('qty');

        return $this->run(fn () => $this->service->receive(
            $id,
            is_array($qty) ? $qty : [],
            (string) $this->request->getPost('received_on'),
            trim((string) $this->request->getPost('received_by_name')),
            trim((string) $this->request->getPost('note')),
            $this->userId(),
        ), 'purchase-orders/' . $id, lang('Purchases.received'), $id);
    }

    /**
     * PO PDF (Pesanan Pembelian) for the vendor.
     *
     * @param int $id PO id.
     *
     * @return ResponseInterface
     */
    public function pdf(int $id): ResponseInterface
    {
        $this->find($id);

        try {
            $doc   = (new \App\Services\PrintDocuments())->purchaseOrder($id);
            $bytes = Pdf::render($doc['view'], $doc['data'], $doc['footer']);
        } catch (Throwable $e) {
            log_message('error', 'PO PDF failed: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setBody(lang('Messages.pdfFailed'));
        }

        return Pdf::respond($this->response, $bytes, $doc['filename'], (string) $this->request->getGet('download') === '1');
    }

    /**
     * Picker: which goods lines of an approved proposal to order from which vendor.
     *
     * @param int $proposalId Proposal id.
     *
     * @return string
     */
    public function fromProposal(int $proposalId): string
    {
        $this->guardProposal($proposalId);
        $proposal = (new ProposalModel())->withDetails()->find($proposalId) ?? throw PageNotFoundException::forPageNotFound();

        return view('purchase_orders/from_proposal', [
            'proposal' => $proposal,
            'lines'    => $this->service->openToOrder($proposalId),
            'vendors'  => (new VendorModel())->activeOptions(),
        ]);
    }

    /**
     * Create the drafts from the picker (vendor[proposal line id] = vendor id | stock, ship[line id] = STORE | CUSTOMER).
     *
     * @param int $proposalId Proposal id.
     *
     * @return RedirectResponse
     */
    public function createFromProposal(int $proposalId): RedirectResponse
    {
        $this->guardProposal($proposalId);
        $vendors = $this->request->getPost('vendor');
        $ship    = $this->request->getPost('ship');

        try {
            $ids = $this->service->createFromProposal($proposalId, is_array($vendors) ? $vendors : [], is_array($ship) ? $ship : [], $this->userId());
        } catch (ValidationFailed $e) {
            return redirect()->back()->with('error', implode(' ', $e->errors));
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Purchase orders from proposal');
        }

        return redirect()->to(count($ids) === 1 ? 'purchase-orders/' . $ids[0] : 'purchase-orders?q=' . rawurlencode((string) ((new ProposalModel())->find($proposalId)['cpl_id'] ?? '')))
            ->with('message', lang('Purchases.createdFromProposal', [count($ids)]));
    }

    /**
     * Render the draft form.
     *
     * @param array<string, mixed>       $po    PO (or defaults).
     * @param list<array<string, mixed>> $items Lines.
     *
     * @return string
     */
    private function form(array $po, array $items): string
    {
        $vendorId = (int) (old('vendor_id') ?? $po['vendor_id'] ?? 0);
        $oldItems = old('items');

        $addressOptions = [];
        $store          = \App\Models\CompanyProfileModel::fullAddress((new \App\Models\CompanyProfileModel())->getProfile() ?? []);

        if ($store !== '') {
            $addressOptions[lang('App.storeAddress') . ': ' . up($store)] = $store;
        }

        $proposalId = (int) (old('proposal_id') ?? $po['proposal_id'] ?? 0);
        $customerId = $proposalId > 0 ? (int) ((new ProposalModel())->find($proposalId)['customer_id'] ?? 0) : 0;

        if ($customerId > 0) {
            $addressOptions += (new \App\Models\CustomerAddressModel())->pickerOptions($customerId);
        }

        // Vendor contracts that can take this PO (ACTIVE, not expired) + the linked one; prices for the line defaults.
        $linked    = (int) (old('contract_id') ?? $po['contract_id'] ?? 0);
        $contracts = [];
        $query     = (new \App\Models\ContractModel())->where('party_type', 'VENDOR')->groupStart()
            ->groupStart()->where('status', 'ACTIVE')->where('end_date >=', date('Y-m-d'))->groupEnd();

        if ($linked > 0) {
            $query->orWhere('id', $linked);
        }

        foreach ($query->groupEnd()->orderBy('id', 'DESC')->findAll() as $c) {
            $contracts[] = ['id' => (int) $c['id'], 'vendor_id' => (int) $c['vendor_id'], 'label' => $c['contract_number'] . ' · ' . up($c['title']),
                'prices' => (new \App\Models\ContractPriceModel())->priceMap((int) $c['id'])];
        }

        return view('purchase_orders/form', [
            'po'      => $po,
            'contracts' => $contracts,
            'addressOptions' => $addressOptions,
            'items'   => is_array($oldItems) ? array_values($oldItems) : array_map(static fn (array $i): array => [
                'id' => $i['id'], 'product_id' => $i['product_id'], 'variant_id' => $i['variant_id'] ?? '', 'proposal_item_id' => $i['proposal_item_id'] ?? '',
                'item_title' => up($i['item_title']), 'item_description' => $i['item_description'] ?? '', 'unit_code' => $i['unit_code'], 'sku' => $i['pl_sku'] ?? '',
                'quantity' => decimal_input($i['quantity']), 'unit_price' => decimal_input($i['unit_price']), 'tax_code' => $i['tax_code'] ?? '',
            ], $items),
            'vendors' => (new VendorModel())->activeOptions($vendorId ?: null),
            'taxes'   => (new TaxRateModel())->validOn(date('Y-m-d')),
        ]);
    }

    /**
     * Run a service call and redirect with its message or error.
     *
     * @param callable $call    Service call.
     * @param string   $to      Redirect target on success.
     * @param string   $message Success message ('' = none).
     * @param int      $id      PO id (error redirect).
     *
     * @return RedirectResponse
     */
    private function run(callable $call, string $to, string $message, int $id): RedirectResponse
    {
        try {
            $call();
        } catch (ValidationFailed $e) {
            return redirect()->to('purchase-orders/' . $id)->with('error', implode(' ', $e->errors));
        } catch (RuntimeException $e) {
            return redirect()->to('purchase-orders/' . $id)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Purchase order action');
        }

        $redirect = redirect()->to($to);

        return $message !== '' ? $redirect->with('message', $message) : $redirect;
    }

    /**
     * PO with details or 404.
     *
     * @param int $id PO id.
     *
     * @return array<string, mixed>
     */
    private function find(int $id): array
    {
        return $this->model->withDetails()->find($id) ?? throw PageNotFoundException::forPageNotFound();
    }

    /**
     * Posted header fields.
     *
     * @return array<string, mixed>
     */
    private function header(): array
    {
        return $this->postFields(PurchaseOrderService::HEADER_FIELDS);
    }

    /**
     * Posted line rows.
     *
     * @return list<array<string, mixed>>
     */
    private function postedItems(): array
    {
        $items = $this->request->getPost('items');

        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }
}
