<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Pdf;
use App\Models\AttachmentModel;
use App\Models\ContractAddendumModel;
use App\Models\ContractModel;
use App\Models\ContractScopeModel;
use App\Models\CustomerModel;
use App\Models\FundingSourceModel;
use App\Models\ProposalModel;
use App\Models\SalesRepModel;
use App\Services\ActivityPanel;
use App\Services\ContractService;
use App\Services\PrintDocuments;
use App\Services\ValidationFailed;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Contracts as ContractsConfig;
use RuntimeException;
use Throwable;

/**
 * Contracts (Kontrak): agreements of the store with a customer, a vendor or another party (ContractService).
 * contracts.view (scoped to the user's schools), contracts.manage (drafts, from a proposal / PO), contracts.approve
 * (approve, activate without scan, addendum, complete, terminate). The signed scan upload activates (AttachmentService).
 */
class Contracts extends BaseController
{
    private ContractModel $model;
    private ContractService $service;

    public function __construct()
    {
        $this->model   = new ContractModel();
        $this->service = new ContractService();
    }

    /**
     * List with filters and ceiling use.
     *
     * @return string
     */
    public function index(): string
    {
        $filters = [
            'q'      => trim((string) $this->request->getGet('q')),
            'status' => (string) $this->request->getGet('status'),
            'party'  => (string) $this->request->getGet('party'),
        ];
        $this->service->checkLazily();
        $rows  = $this->scope()->contracts($this->model->search($filters))->paginate(20);
        $usage = [];

        foreach ($rows as $c) {
            $usage[(int) $c['id']] = $this->service->usage((int) $c['id']);
        }

        return view('contracts/index', ['contracts' => $rows, 'usage' => $usage, 'pager' => $this->model->pager, 'filters' => $filters]);
    }

    /**
     * Contract page: ceiling use, call-off orders, addenda, activities, files.
     *
     * @param int $id Contract id.
     *
     * @return string
     */
    public function show(int $id): string
    {
        $contract = $this->find($id);
        $callOffs = $contract['party_type'] === 'CUSTOMER' ? (new ProposalModel())->withDetails()->where('client_proposal_list.contract_id', $id)->orderBy('client_proposal_list.id')->findAll() : [];
        $orders   = $contract['party_type'] === 'VENDOR' ? (new \App\Models\PurchaseOrderModel())->where('contract_id', $id)->orderBy('id')->findAll() : [];
        $state    = $this->service->stateFunded($contract);
        $close    = [];

        if ($state) {
            $orders = array_map(static fn (array $p): array => ['id' => $p['id'], 'date' => $p['created_at']], array_filter($callOffs, static fn (array $p): bool => ! str_starts_with($p['status_code'], 'CANCEL')));
            $close  = ContractService::closeOrders(array_values($orders), config(ContractsConfig::class)->splitNoticeDays);
        }

        return view('contracts/show', [
            'contract'  => $contract,
            'usage'     => $this->service->usage($id),
            'wh'        => (new \App\Services\WithholdingEstimate())->forContract($contract),
            'callOffs'  => $callOffs,
            'purchaseOrders' => $orders,
            'addenda'   => (new ContractAddendumModel())->forContract($id),
            'state'     => $state,
            'close'     => $close,
            'activityPanel' => user_can('crm.view') && $contract['party_type'] === 'CUSTOMER' ? ActivityPanel::forContract($contract, $this->scope()) : null,
            'files'     => (new AttachmentModel())->forEntities(['contract' => [$id]]),
            'prices'    => (new \App\Models\ContractPriceModel())->forContract($id),
            'stages'    => $stages = (new \App\Models\ContractStageModel())->forContract($id),
            'stageBlocks' => (new \App\Services\ContractStageService())->blocks($contract, $stages),
            'project'   => $project = (new \App\Services\ContractStageService())->projectProposal($id),
            'stagePlan' => \App\Services\ContractStageService::planAmounts(isset($project['grand_total']) ? (string) $project['grand_total'] : null, $stages),
            'missing'   => $contract['status'] === 'DRAFT' ? $this->service->missing($contract) : [],
        ]);
    }

    /**
     * New draft form (?customer=ID or ?vendor=ID preselects the party; ?party=OTHER).
     *
     * @return string
     */
    public function new(): string
    {
        $customerId = (int) $this->request->getGet('customer');
        $vendorId   = (int) $this->request->getGet('vendor');

        $contract = match (true) {
            $customerId > 0 && $this->scope()->canCustomer($customerId) => ['customer_id' => $customerId] + $this->service->defaults($customerId),
            $vendorId > 0                                               => ['vendor_id' => $vendorId] + $this->service->defaults(0, 'VENDOR'),
            default => $this->service->defaults(0, in_array($this->request->getGet('party'), ContractModel::PARTIES, true) ? (string) $this->request->getGet('party') : 'CUSTOMER'),
        };

        return $this->form($contract);
    }

    /**
     * Draft contract from an approved proposal (customer, value, prices); the proposal becomes its first order.
     *
     * @param int $proposalId Proposal id.
     *
     * @return RedirectResponse
     */
    public function fromProposal(int $proposalId): RedirectResponse
    {
        $this->guardProposal($proposalId);

        try {
            $id = $this->service->fromProposal($proposalId, (bool) $this->request->getPost('with_prices'), $this->userId());
        } catch (RuntimeException $e) {
            return redirect()->to('proposals/' . $proposalId)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Contract from proposal');
        }

        return redirect()->to('contracts/' . $id)->with('message', lang('Contracts.createdFromOrder'));
    }

    /**
     * Draft supply contract from a sent purchase order (vendor, value, purchase prices); the PO becomes its first order.
     *
     * @param int $poId Purchase order id.
     *
     * @return RedirectResponse
     */
    public function fromPurchaseOrder(int $poId): RedirectResponse
    {
        if (! user_can('purchases.view')) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            $id = $this->service->fromPurchaseOrder($poId, (bool) $this->request->getPost('with_prices'), $this->userId());
        } catch (RuntimeException $e) {
            return redirect()->to('purchase-orders/' . $poId)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Contract from purchase order');
        }

        return redirect()->to('contracts/' . $id)->with('message', lang('Contracts.createdFromOrder'));
    }

    /**
     * Store a draft.
     *
     * @return RedirectResponse
     */
    public function create(): RedirectResponse
    {
        $data = $this->postFields(ContractService::FIELDS);

        if (($data['party_type'] ?? 'CUSTOMER') === 'CUSTOMER' && (int) $data['customer_id'] > 0 && ! $this->scope()->canCustomer((int) $data['customer_id'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        try {
            $id = $this->service->create($data, $this->userId());
        } catch (ValidationFailed $e) {
            return $this->backWithErrors($e->errors);
        } catch (Throwable $e) {
            return $this->failed($e, 'Contract create');
        }

        return redirect()->to('contracts/' . $id)->with('message', lang('Contracts.created'));
    }

    /**
     * Edit form (draft: everything; active: notes, sales rep, signatories).
     *
     * @param int $id Contract id.
     *
     * @return RedirectResponse|string
     */
    public function edit(int $id): RedirectResponse|string
    {
        $contract = $this->find($id);

        if (! in_array($contract['status'], ['DRAFT', 'APPROVED', 'ACTIVE', 'EXPIRED'], true)) {
            return redirect()->to('contracts/' . $id)->with('error', lang('Contracts.closedNoEdit'));
        }

        return $this->form($contract);
    }

    /**
     * Save changes.
     *
     * @param int $id Contract id.
     *
     * @return RedirectResponse
     */
    public function update(int $id): RedirectResponse
    {
        $contract = $this->find($id);
        $data     = $this->postFields(ContractService::FIELDS);
        $data['customer_id'] = $contract['status'] === 'DRAFT' && (int) $data['customer_id'] > 0 && $this->scope()->canCustomer((int) $data['customer_id'])
            ? $data['customer_id'] : $contract['customer_id'];

        if ($contract['status'] !== 'DRAFT') {
            $data['party_type'] = $contract['party_type'];
        }

        try {
            $this->service->update($id, $data);
        } catch (ValidationFailed $e) {
            return $this->backWithErrors($e->errors);
        } catch (RuntimeException $e) {
            return redirect()->to('contracts/' . $id)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Contract update');
        }

        return redirect()->to('contracts/' . $id)->with('message', lang('Contracts.saved'));
    }

    /**
     * Approve a draft (contracts.approve): number; the signed scan then activates it.
     *
     * @param int $id Contract id.
     *
     * @return RedirectResponse
     */
    public function approve(int $id): RedirectResponse
    {
        $this->find($id);
        $number = null;

        $response = $this->run($id, function () use ($id, &$number): void {
            $number = $this->service->approve($id, $this->userId());
        }, '');

        return $number !== null ? $response->with('message', lang('Contracts.approvedMessage', [$number])) : $response;
    }

    /**
     * Activate an approved contract without a signed scan (reason required).
     *
     * @param int $id Contract id.
     *
     * @return RedirectResponse
     */
    public function activate(int $id): RedirectResponse
    {
        $this->find($id);

        return $this->run($id, fn () => $this->service->activate($id, $this->userId(), (string) $this->request->getPost('reason')), lang('Contracts.activatedMessage'));
    }

    /**
     * Record an addendum (new ceiling / end date, reason, revised budget reference).
     *
     * @param int $id Contract id.
     *
     * @return RedirectResponse
     */
    public function addendum(int $id): RedirectResponse
    {
        $this->find($id);
        $post    = $this->postFields(['new_ceiling', 'new_end_date', 'reason', 'budget_reference']);
        $rows    = $this->request->getPost('prices');
        $changes = is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];

        return $this->run($id, fn () => $this->service->addendum($id, (string) $post['new_ceiling'], (string) $post['new_end_date'], (string) $post['reason'], (string) $post['budget_reference'], $this->userId(), $changes), lang('Contracts.addendumSaved'));
    }

    /**
     * Add or change an agreed price (draft contract).
     *
     * @param int $id Contract id.
     *
     * @return RedirectResponse
     */
    public function savePrice(int $id): RedirectResponse
    {
        $this->find($id);

        return $this->run($id, fn () => $this->service->savePrice($id, $this->postFields(['product_id', 'variant_id', 'unit_price', 'note'])), lang('Contracts.priceSaved'), '#prices');
    }

    /**
     * Remove an agreed price (draft contract).
     *
     * @param int $id      Contract id.
     * @param int $priceId Price row id.
     *
     * @return RedirectResponse
     */
    public function deletePrice(int $id, int $priceId): RedirectResponse
    {
        $this->find($id);

        return $this->run($id, fn () => $this->service->deletePrice($id, $priceId), lang('Contracts.priceDeleted'), '#prices');
    }

    /**
     * Save the stage plan of a draft project contract (stages[n][kind|title|percent|planned_date]).
     *
     * @param int $id Contract id.
     *
     * @return RedirectResponse
     */
    public function saveStages(int $id): RedirectResponse
    {
        $this->find($id);
        $rows = $this->request->getPost('stages');

        return $this->run($id, fn () => (new \App\Services\ContractStageService())->savePlan($id, is_array($rows) ? array_values(array_filter($rows, 'is_array')) : []), lang('Contracts.stagesSaved'), '#stages');
    }

    /**
     * Record the guarantee of the down payment stage.
     *
     * @param int $id      Contract id.
     * @param int $stageId Stage id.
     *
     * @return RedirectResponse
     */
    public function stageGuarantee(int $id, int $stageId): RedirectResponse
    {
        $this->stageOf($id, $stageId);

        return $this->run($id, fn () => (new \App\Services\ContractStageService())->setGuarantee($stageId, (string) $this->request->getPost('guarantee_reference')), lang('Contracts.guaranteeSaved'), '#stages');
    }

    /**
     * Record the handover (BAST) of a progress / retention stage.
     *
     * @param int $id      Contract id.
     * @param int $stageId Stage id.
     *
     * @return RedirectResponse
     */
    public function stageBast(int $id, int $stageId): RedirectResponse
    {
        $this->stageOf($id, $stageId);

        return $this->run($id, fn () => (new \App\Services\ContractStageService())->recordBast($stageId, $this->postFields(['bast_date', 'bast_received_by', 'work_progress', 'bast_note'])), lang('Contracts.bastSaved'), '#stages');
    }

    /**
     * Create the draft invoice of a stage and open it.
     *
     * @param int $id      Contract id.
     * @param int $stageId Stage id.
     *
     * @return RedirectResponse
     */
    public function stageInvoice(int $id, int $stageId): RedirectResponse
    {
        $this->stageOf($id, $stageId);

        try {
            $invoiceId = (new \App\Services\ContractStageService())->createInvoice($stageId, $this->userId());
        } catch (RuntimeException $e) {
            return redirect()->to('contracts/' . $id . '#stages')->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Stage invoice');
        }

        return redirect()->to('invoices/' . $invoiceId)->with('message', lang('Contracts.stageInvoiceCreated'));
    }

    /**
     * Handover report (BAST) PDF of a stage.
     *
     * @param int $id      Contract id.
     * @param int $stageId Stage id.
     *
     * @return ResponseInterface
     */
    public function stageBastPdf(int $id, int $stageId): ResponseInterface
    {
        $this->stageOf($id, $stageId);

        return $this->renderPdf(fn () => (new PrintDocuments())->stageHandover($stageId));
    }

    /**
     * Stage of a visible contract, or 404.
     *
     * @param int $id      Contract id.
     * @param int $stageId Stage id.
     *
     * @return array<string, mixed>
     */
    private function stageOf(int $id, int $stageId): array
    {
        $this->find($id);

        return (new \App\Models\ContractStageModel())->where('contract_id', $id)->find($stageId) ?? throw PageNotFoundException::forPageNotFound();
    }

    /**
     * Mark the contract completed (note optional).
     *
     * @param int $id Contract id.
     *
     * @return RedirectResponse
     */
    public function complete(int $id): RedirectResponse
    {
        $this->find($id);

        return $this->run($id, fn () => $this->service->close($id, true, (string) $this->request->getPost('reason'), $this->userId()), lang('Contracts.completed'));
    }

    /**
     * Terminate the contract (reason required).
     *
     * @param int $id Contract id.
     *
     * @return RedirectResponse
     */
    public function terminate(int $id): RedirectResponse
    {
        $this->find($id);

        return $this->run($id, fn () => $this->service->close($id, false, (string) $this->request->getPost('reason'), $this->userId()), lang('Contracts.terminated'));
    }

    /**
     * Contract PDF.
     *
     * @param int $id Contract id.
     *
     * @return ResponseInterface
     */
    public function pdf(int $id): ResponseInterface
    {
        $this->find($id);

        return $this->renderPdf(fn () => (new PrintDocuments())->contract($id));
    }

    /**
     * Addendum PDF.
     *
     * @param int $id Contract id.
     * @param int $no Addendum number.
     *
     * @return ResponseInterface
     */
    public function addendumPdf(int $id, int $no): ResponseInterface
    {
        $this->find($id);

        return $this->renderPdf(fn () => (new PrintDocuments())->contractAddendum($id, $no));
    }

    /**
     * Render a PrintDocuments result as PDF.
     *
     * @param callable $build Returns PrintDocuments::result() data.
     *
     * @return ResponseInterface
     */
    private function renderPdf(callable $build): ResponseInterface
    {
        try {
            $doc   = $build();
            $bytes = Pdf::render($doc['view'], $doc['data'], $doc['footer']);
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            log_message('error', 'Contract PDF failed: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setBody(lang('Messages.pdfFailed'));
        }

        return Pdf::respond($this->response, $bytes, $doc['filename'], (string) $this->request->getGet('download') === '1');
    }

    /**
     * Render the form.
     *
     * @param array<string, mixed> $contract Contract (or defaults).
     *
     * @return string
     */
    private function form(array $contract): string
    {
        $customerId = (int) (old('customer_id') ?? $contract['customer_id'] ?? 0);

        return view('contracts/form', [
            'contract' => $contract,
            'customer' => $customerId > 0 && $this->scope()->canCustomer($customerId) ? (new CustomerModel())->find($customerId) : null,
            'vendors'  => (new \App\Models\VendorModel())->activeOptions((int) ($contract['vendor_id'] ?? 0) ?: null),
            'scopes'   => (new ContractScopeModel())->options(),
            'funding'  => (new FundingSourceModel())->options(),
            'reps'     => (new SalesRepModel())->activeOptions(array_filter([(int) ($contract['sales_rep_id'] ?? 0)])),
            'state'    => config(ContractsConfig::class)->stateFunding,
        ]);
    }

    /**
     * Run a service call and redirect back to the contract.
     *
     * @param int      $id      Contract id.
     * @param callable $call    Service call.
     * @param string   $message Success message ('' = set by the caller).
     * @param string   $anchor  Part of the page to return to (e.g. "#prices").
     *
     * @return RedirectResponse
     */
    private function run(int $id, callable $call, string $message, string $anchor = ''): RedirectResponse
    {
        try {
            $call();
        } catch (ValidationFailed $e) {
            return redirect()->to('contracts/' . $id)->with('error', implode(' ', $e->errors));
        } catch (RuntimeException $e) {
            return redirect()->to('contracts/' . $id)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Contract action');
        }

        $redirect = redirect()->to('contracts/' . $id . $anchor);

        return $message !== '' ? $redirect->with('message', $message) : $redirect;
    }

    /**
     * Visible contract with details, or 404.
     *
     * @param int $id Contract id.
     *
     * @return array<string, mixed>
     */
    private function find(int $id): array
    {
        $contract = $this->model->withDetails()->find($id);

        if ($contract === null || ! $this->scope()->canCustomer((int) $contract['customer_id'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $contract;
    }
}
