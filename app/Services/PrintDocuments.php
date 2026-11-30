<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Pdf;
use App\Models\AgreementModel;
use App\Models\BankAccountModel;
use App\Models\CompanyProfileModel;
use App\Models\CustomerAddressModel;
use App\Models\CustomerContactModel;
use App\Models\CustomerModel;
use App\Models\DeliveryNoteItemModel;
use App\Models\DeliveryNoteModel;
use App\Models\InvoiceItemModel;
use App\Models\InvoiceModel;
use App\Models\InvoiceWithholdingModel;
use App\Models\PaymentModel;
use App\Models\PaymentWithholdingModel;
use App\Models\ProposalItemModel;
use App\Models\ProposalModel;
use App\Models\SchoolLevelModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\Documents;

/**
 * Data for the printed documents (views in app/Views/pdf/). Everything comes from the stored document rows
 * (copied values), never from current product data. Each method returns
 * ['view' => ..., 'data' => ..., 'filename' => ..., 'footer' => ...] for App\Libraries\Pdf.
 *
 * Seller = the company profile (the store, Warung Sahabat); the group (de'makmur) is printed in the footer.
 */
final class PrintDocuments
{
    private DocumentVerification $verification;

    public function __construct()
    {
        $this->verification = new DocumentVerification();
    }

    /**
     * Surat Penawaran Harga (proposal / quotation).
     *
     * @param int $id Proposal id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function proposal(int $id): array
    {
        $proposal = (new ProposalModel())->withDetails()->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $number   = ProposalModel::displayNumber($proposal, 'id');
        $items    = (new ProposalItemModel())->forProposal($id);

        return $this->result('pdf/proposal', 'QUO', $id, $number, [
            'proposal'  => $proposal,
            'items'     => $items,
            'wh'        => (new WithholdingEstimate())->forProposal($proposal, $items),
            'customer'  => $this->customer((int) $proposal['customer_id']),
            'contact'   => $this->contact($proposal['contact_person_id']),
            'watermark' => match ($proposal['status_code']) {
                ProposalWorkflow::DRAFT, ProposalWorkflow::UNDER_REVIEW         => 'DRAFT',
                ProposalWorkflow::CANCEL_BY_CLIENT, ProposalWorkflow::CANCEL_BY_STORE => 'BATAL',
                default                                                          => null,
            },
        ], 'Penawaran ' . $number . ((int) ($proposal['revision_no'] ?? 0) >= 2 ? ' rev' . (int) $proposal['revision_no'] : ''));
    }

    /**
     * Surat Perintah Kerja (agreement) of an approved proposal.
     *
     * @param int $proposalId Proposal id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function agreement(int $proposalId): array
    {
        $agreement = (new AgreementModel())->forProposal($proposalId) ?? throw PageNotFoundException::forPageNotFound();
        $proposal  = (new ProposalModel())->withDetails()->find($proposalId) ?? throw PageNotFoundException::forPageNotFound();
        $number    = $agreement['agreement_number'];

        // The SPK keeps showing the version it was made on; later changes are addenda.
        $signed = $agreement['revision_no'] ? AgreementService::revisionContent($proposalId, (int) $agreement['revision_no']) : null;

        if ($signed !== null) {
            $proposal = array_merge($proposal, array_intersect_key($signed, array_flip(['subtotal', 'discount_total', 'tax_total', 'grand_total'])));
        }

        $items = $signed['items'] ?? (new ProposalItemModel())->forProposal($proposalId);

        return $this->result('pdf/agreement', 'SPK', (int) $agreement['id'], $number, [
            'agreement' => $agreement,
            'proposal'  => $proposal,
            'items'     => $items,
            'wh'        => (new WithholdingEstimate())->forDocument($proposal, $items, (string) $proposal['grand_total'], (string) $proposal['tax_total'], (string) $agreement['agreement_date']),
            'customer'  => $this->customer((int) $proposal['customer_id']),
            'terms'     => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $agreement['terms'])))),
            'contractNumber' => $this->contractNumber($proposalId),
            'watermark' => in_array($proposal['status_code'], [ProposalWorkflow::CANCEL_BY_CLIENT, ProposalWorkflow::CANCEL_BY_STORE], true) ? 'BATAL' : null,
        ], 'SPK ' . $number);
    }

    /**
     * Adendum SPK by its row id (combined order report).
     *
     * @param int $addendumId agreement_addendum id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function addendumById(int $addendumId): array
    {
        $row = db_connect()->table('agreement_addendum d')->select('d.addendum_no, a.proposal_id')->join('agreement a', 'a.id = d.agreement_id')
            ->where('d.id', $addendumId)->get()->getRowArray() ?? throw PageNotFoundException::forPageNotFound();

        return $this->addendum((int) $row['proposal_id'], (int) $row['addendum_no']);
    }

    /**
     * Adendum SPK: the agreed change of an SPK (old and new lines, totals, reason). Printed without a QR code
     * (verification covers the SPK itself).
     *
     * @param int $proposalId Proposal id.
     * @param int $no         Addendum number.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function addendum(int $proposalId, int $no): array
    {
        $agreement = (new AgreementModel())->forProposal($proposalId) ?? throw PageNotFoundException::forPageNotFound();
        $addendum  = (new \App\Models\AgreementAddendumModel())->where(['agreement_id' => $agreement['id'], 'addendum_no' => $no])->first() ?? throw PageNotFoundException::forPageNotFound();
        $proposal  = (new ProposalModel())->withDetails()->find($proposalId) ?? throw PageNotFoundException::forPageNotFound();
        $old       = $addendum['from_revision'] ? AgreementService::revisionContent($proposalId, (int) $addendum['from_revision']) : null;
        $new       = AgreementService::revisionContent($proposalId, (int) $addendum['to_revision']) ?? throw PageNotFoundException::forPageNotFound();
        $toSnap    = static fn (array $items): array => array_map(static fn (array $i): array => [
            'line_id' => $i['id'], 'title' => $i['item_title'], 'description' => $i['item_description'], 'unit' => $i['unit_code'],
            'quantity' => $i['cpi_quantity'], 'unit_price' => $i['unit_price'], 'discount' => $i['discount_amount'], 'tax_rate' => $i['tax_rate'], 'line_total' => $i['line_total'],
        ], $items);

        return $this->result('pdf/agreement_addendum', 'SPK', (int) $agreement['id'], $addendum['addendum_number'], [
            'agreement' => $agreement,
            'addendum'  => $addendum,
            'proposal'  => $proposal,
            'customer'  => $this->customer((int) $proposal['customer_id']),
            'changes'   => ProposalRevisions::diff($toSnap($old['items'] ?? []), $toSnap($new['items'])),
            'old'       => $old,
            'new'       => $new,
            'delta'     => bcsub((string) $addendum['new_grand_total'], (string) $addendum['old_grand_total'], 2),
            'wh'        => (new WithholdingEstimate())->forDocument($proposal, $new['items'], (string) $new['grand_total'], (string) $new['tax_total'], (string) $addendum['addendum_date']),
            'watermark' => null,
        ], 'Adendum SPK ' . $addendum['addendum_number'], false);
    }

    /**
     * Surat Perjanjian / Kontrak: parties, scope, ceiling, validity, references, clauses, signatures (verification QR).
     *
     * @param int $id Contract id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function contract(int $id): array
    {
        $contract = (new \App\Models\ContractModel())->withDetails()->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $number   = \App\Models\ContractModel::displayNumber($contract);
        $status   = \App\Models\ContractModel::displayStatus($contract);

        return $this->result('pdf/contract', 'KTR', $id, $number, [
            'contract'  => $contract,
            'customer'  => $this->contractParty($contract),
            'addenda'   => (new \App\Models\ContractAddendumModel())->forContract($id),
            'prices'    => (new \App\Models\ContractPriceModel())->forContract($id),
            'wh'        => (new WithholdingEstimate())->forContract($contract),
            'terms'     => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $contract['terms'])))),
            'watermark' => match ($status) {
                'DRAFT'      => 'DRAFT',
                'TERMINATED' => 'BATAL',
                default      => null,
            },
        ], 'Kontrak ' . $number, $contract['status'] !== 'DRAFT');
    }

    /**
     * Adendum Kontrak: the agreed change (ceiling, end date) old → new, reason, revised budget reference.
     *
     * @param int $id Contract id.
     * @param int $no Addendum number.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function contractAddendum(int $id, int $no): array
    {
        $contract = (new \App\Models\ContractModel())->withDetails()->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $addendum = (new \App\Models\ContractAddendumModel())->where(['contract_id' => $id, 'addendum_no' => $no])->first() ?? throw PageNotFoundException::forPageNotFound();

        return $this->result('pdf/contract_addendum', 'KTR', $id, $addendum['addendum_number'], [
            'contract'  => $contract,
            'addendum'  => $addendum,
            'prices'    => json_decode((string) ($addendum['prices'] ?? ''), true) ?: [],
            'customer'  => $this->contractParty($contract),
            'watermark' => null,
        ], 'Adendum Kontrak ' . $addendum['addendum_number'], false);
    }

    /**
     * Handover report of a project stage: Berita Acara Kemajuan Pekerjaan (progress) or Serah Terima Pekerjaan (final).
     *
     * @param int $stageId Stage id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function stageHandover(int $stageId): array
    {
        $stage    = (new \App\Models\ContractStageModel())->find($stageId) ?? throw PageNotFoundException::forPageNotFound();
        $contract = (new \App\Models\ContractModel())->withDetails()->find((int) $stage['contract_id']) ?? throw PageNotFoundException::forPageNotFound();

        if (empty($stage['bast_number'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        $project = (new ContractStageService())->projectProposal((int) $contract['id']);

        return $this->result('pdf/stage_handover', 'TRM', $stageId, (string) $stage['bast_number'], [
            'stage'     => $stage,
            'contract'  => $contract,
            'project'   => $project,
            'customer'  => $this->customer((int) $contract['customer_id']),
            'watermark' => null,
        ], 'BAST ' . $stage['bast_number']);
    }

    /**
     * Invoice.
     *
     * @param int $id Invoice id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function invoice(int $id): array
    {
        $invoice = (new InvoiceModel())->withDetails()->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $items   = (new InvoiceItemModel())->forInvoice($id);
        $isDraft = $invoice['status_code'] === InvoiceWorkflow::DRAFT;
        $number  = InvoiceModel::displayNumber($invoice);
        $rows    = $isDraft ? (new InvoiceService())->calculateWithholding($invoice, $items, date('Y-m-d')) : (new InvoiceWithholdingModel())->forInvoice($id);

        return $this->result('pdf/invoice', 'INV', $id, $number, [
            'invoice'     => $invoice,
            'items'       => $items,
            'withholding' => $rows,
            'wh'          => InvoiceModel::withholdingSummary($invoice, $rows),
            'customer'    => $this->customer((int) $invoice['customer_id']),
            'bank'        => $invoice['bank_account_id'] ? (new BankAccountModel())->withDeleted()->find($invoice['bank_account_id']) : null,
            'agreement'   => $invoice['proposal_id'] ? (new AgreementModel())->forProposal((int) $invoice['proposal_id']) : null,
            'contractNumber' => $this->contractNumber($invoice['proposal_id'] ? (int) $invoice['proposal_id'] : null),
            'stage'          => ! empty($invoice['contract_stage_id']) ? (new \App\Models\ContractStageModel())->find((int) $invoice['contract_stage_id']) : null,
            'watermark'   => match ($invoice['status_code']) {
                InvoiceWorkflow::DRAFT                           => 'DRAFT',
                InvoiceWorkflow::VOID, InvoiceWorkflow::CANCELLED => 'BATAL',
                InvoiceWorkflow::PAID                            => 'LUNAS',
                default                                          => null,
            },
        ], 'Invoice ' . $number, ! $isDraft);
    }

    /**
     * Kwitansi (receipt) of one payment: cash received plus the taxes withheld with it.
     *
     * @param int $paymentId Payment id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function receipt(int $paymentId): array
    {
        $payment = (new PaymentModel())->withDetails()->find($paymentId) ?? throw PageNotFoundException::forPageNotFound();
        $invoice = (new InvoiceModel())->withDetails()->find((int) $payment['invoice_id']);
        $taxes   = (new PaymentWithholdingModel())->where('payment_id', $paymentId)->orderBy('id')->findAll();
        $gross   = bcadd((string) $payment['amount'], (string) $payment['withheld'], 2);
        $number  = $payment['receipt_number'] ?: 'KW-' . $paymentId;

        return $this->result('pdf/receipt', 'KW', $paymentId, $number, [
            'payment'   => $payment,
            'invoice'   => $invoice,
            'taxes'     => $taxes,
            'gross'     => $gross,
            'customer'  => $this->customer((int) $invoice['customer_id']),
            'stampDuty' => bccomp($gross, config(Documents::class)->stampDutyThreshold, 2) > 0,
            'watermark' => $payment['reversed_at'] !== null ? 'BATAL' : null,
        ], 'Kwitansi ' . $number);
    }

    /**
     * Surat Jalan (delivery note).
     *
     * @param int $id Delivery note id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function deliveryNote(int $id): array
    {
        $data   = $this->deliveryData($id);
        $number = $data['note']['delivery_number'];

        return $this->result('pdf/delivery_note', 'DO', $id, $number, $data, 'Surat Jalan ' . $number);
    }

    /**
     * Berita Acara Serah Terima (handover report) of a delivery note. Number derived from the DO number.
     *
     * @param int $id Delivery note id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function handover(int $id): array
    {
        $data   = $this->deliveryData($id);
        $number = $data['note']['handover_number'] ?: self::handoverNumber($data['note']['delivery_number']);
        $date   = $data['note']['delivered_at'] ?? $data['note']['ship_date'] ?? date('Y-m-d');

        return $this->result('pdf/handover', 'BAST', $id, $number, $data + [
            'handoverDate' => substr((string) $date, 0, 10),
        ], 'BAST ' . $number);
    }

    /**
     * Cover and index of the combined order report (OrderBundle).
     *
     * @param int                        $proposalId Proposal id.
     * @param array<string, mixed>|null  $invoice    Active invoice with details (paid), or null.
     * @param list<array<string, mixed>> $parts      Index rows: title, group, page (start page), pages, merged (bool).
     * @param array<string, string|null> $dates      paid / delivered dates (Y-m-d) or null.
     * @param array<string, array{from: ?string, to: ?string, days: ?float}> $leadTimes LeadTime::durations() of the order.
     * @param bool                       $hasGoods   The order has goods (delivery steps apply).
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function bundleCover(int $proposalId, ?array $invoice, array $parts, array $dates, array $leadTimes = [], bool $hasGoods = true): array
    {
        $proposal = (new ProposalModel())->withDetails()->find($proposalId) ?? throw PageNotFoundException::forPageNotFound();
        $number   = ProposalModel::displayNumber($proposal, 'id');

        return $this->result('pdf/order_bundle', 'QUO', $proposalId, $number, [
            'proposal'  => $proposal,
            'invoice'   => $invoice,
            'customer'  => $this->customer((int) $proposal['customer_id']),
            'parts'     => $parts,
            'dates'     => $dates,
            'leadTimes' => $leadTimes,
            'hasGoods'  => $hasGoods,
            'watermark' => null,
        ], 'Laporan ' . $number, false);
    }

    /**
     * Purchase order (Pesanan Pembelian) to a vendor. Internal cost document: no verification QR.
     *
     * @param int $id PO id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function purchaseOrder(int $id): array
    {
        $po     = (new \App\Models\PurchaseOrderModel())->withDetails()->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $number = \App\Models\PurchaseOrderModel::displayNumber($po);
        $vendor = [
            'cl_organization_name' => $po['vd_name'],
            'cl_tax_id'            => $po['vendor_npwp'],
            'address_text'         => trim(implode(', ', array_filter([(string) $po['vendor_address'], ($po['vendor_district'] ?? '') !== '' && $po['vendor_district'] !== null ? 'kec. ' . $po['vendor_district'] : '', (string) $po['vendor_city'], (string) $po['vendor_province']]))),
        ];

        return $this->result('pdf/purchase_order', 'PO', $id, $number, [
            'po'        => $po,
            'vendor'    => $vendor,
            'items'     => (new \App\Models\PurchaseOrderItemModel())->forOrder($id),
            'watermark' => match ($po['status']) {
                'DRAFT'     => 'DRAFT',
                'CANCELLED' => 'BATAL',
                default     => null,
            },
        ], 'Pesanan Pembelian ' . $number, false);
    }

    /**
     * "Riwayat pesanan" appendix of the combined order report (OrderTimeline).
     *
     * @param int $proposalId Proposal id.
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    public function orderTimeline(int $proposalId): array
    {
        $proposal = (new ProposalModel())->withDetails()->find($proposalId) ?? throw PageNotFoundException::forPageNotFound();
        $number   = ProposalModel::displayNumber($proposal, 'id');

        return $this->result('pdf/order_timeline', 'QUO', $proposalId, $number, [
            'proposal'  => $proposal,
            'events'    => (new OrderTimeline())->forProposal($proposalId),
            'watermark' => null,
        ], 'Riwayat ' . $number, false);
    }

    /**
     * BAST number of a delivery note: DO/2026/11/0001 -> BAST/2026/11/0001.
     *
     * @param string $deliveryNumber Delivery note number.
     *
     * @return string
     */
    public static function handoverNumber(string $deliveryNumber): string
    {
        return (string) preg_replace('/^DO\//', 'BAST/', $deliveryNumber);
    }

    /**
     * Shared data of delivery documents.
     *
     * @param int $id Delivery note id.
     *
     * @return array<string, mixed>
     */
    private function deliveryData(int $id): array
    {
        $note    = (new DeliveryNoteModel())->withDetails()->find($id) ?? throw PageNotFoundException::forPageNotFound();
        $invoice = (new InvoiceModel())->withDetails()->find((int) $note['invoice_id']);

        return [
            'note'      => $note,
            'items'     => (new DeliveryNoteItemModel())->forNote($id),
            'invoice'   => $invoice,
            'customer'  => $this->customer((int) $invoice['customer_id']),
            'agreement' => $invoice['proposal_id'] ? (new AgreementModel())->forProposal((int) $invoice['proposal_id']) : null,
            'watermark' => $note['cancelled_at'] !== null ? 'BATAL' : null,
        ];
    }

    /**
     * Customer block: name, school data, default billing address.
     *
     * @param int $customerId Customer id.
     *
     * @return array<string, mixed>
     */
    private function customer(int $customerId): array
    {
        $customer  = (new CustomerModel())->withDeleted()->find($customerId) ?? [];
        $addresses = (new CustomerAddressModel())->forCustomer($customerId);
        $billing   = array_values(array_filter($addresses, static fn (array $a): bool => $a['address_type'] === 'BILLING'));
        $address   = $billing[0] ?? $addresses[0] ?? null;
        $level     = ! empty($customer['school_level_id']) ? (new SchoolLevelModel())->find($customer['school_level_id']) : null;

        return $customer + [
            'address_text' => $address !== null ? CustomerAddressModel::format($address) : '',
            'level_name'   => $level['name'] ?? null,
        ];
    }

    /**
     * The other party of a contract in the shape of customer() (cl_organization_name, address_text, cl_tax_id) plus
     * the printed roles: customer = Pemesan (store = Penyedia), vendor = Penyedia (store = Pembeli), other = Mitra.
     *
     * @param array<string, mixed> $contract Contract row.
     *
     * @return array<string, mixed>
     */
    private function contractParty(array $contract): array
    {
        return match ($contract['party_type'] ?? 'CUSTOMER') {
            'VENDOR' => (static function () use ($contract): array {
                $v = (new \App\Models\VendorModel())->withDeleted()->find((int) $contract['vendor_id']) ?? [];

                return ['cl_organization_name' => up((string) ($v['vd_name'] ?? '')), 'cl_tax_id' => $v['npwp'] ?? null,
                    'address_text' => up(implode(', ', array_filter([$v['address'] ?? '', ! empty($v['district']) ? 'kec. ' . $v['district'] : '', $v['city'] ?? '', $v['province'] ?? '']))),
                    'party_role' => 'Penyedia', 'store_role' => 'Pembeli'];
            })(),
            'OTHER' => ['cl_organization_name' => up((string) $contract['party_name']), 'cl_tax_id' => $contract['party_tax_id'],
                'address_text' => up((string) $contract['party_address']), 'party_role' => 'Mitra', 'store_role' => 'Mitra'],
            default => $this->customer((int) $contract['customer_id']) + ['party_role' => 'Pemesan', 'store_role' => 'Penyedia'],
        };
    }

    /**
     * Number of the contract a proposal is a call-off of ('' when none or still a draft).
     *
     * @param int|null $proposalId Proposal id.
     *
     * @return string
     */
    private function contractNumber(?int $proposalId): string
    {
        if ($proposalId === null) {
            return '';
        }

        $row = db_connect()->table('client_proposal_list p')->select('c.contract_number')->join('contract c', 'c.id = p.contract_id')
            ->where('p.id', $proposalId)->get()->getRowArray();

        return $row === null || str_starts_with((string) $row['contract_number'], \App\Models\ContractModel::DRAFT_PREFIX) ? '' : (string) $row['contract_number'];
    }

    /**
     * Contact person row (or null).
     *
     * @param int|string|null $contactId Contact id.
     *
     * @return array<string, mixed>|null
     */
    private function contact(int|string|null $contactId): ?array
    {
        $contact = $contactId ? (new CustomerContactModel())->findWithPerson((int) $contactId) : null;

        return $contact === null ? null : $contact + ['role_label' => CustomerContactModel::roleLabel($contact, 'id')];
    }

    /**
     * Add the common context (company, logos, verification QR, place) and build the result.
     *
     * @param string               $view     View name.
     * @param string               $type     DocumentVerification type.
     * @param int                  $docId    Document id for the verification token.
     * @param string               $number   Document number.
     * @param array<string, mixed> $data     Document data.
     * @param string               $filename File name (without .pdf).
     * @param bool                 $verify   Print the verification QR (not for drafts).
     *
     * @return array{view: string, data: array<string, mixed>, filename: string, footer: string}
     */
    /**
     * Name / title / address columns that are stored in lower case (see BaseModel::$lowercase). Printed in upper case.
     */
    private const NAME_COLUMNS = [
        'cl_organization_name', 'customer_name', 'address_text', 'billing_address', 'shipping_address', 'address_line', 'city', 'province',
        'rep_name', 'cpl_proposal_title', 'item_title', 'client_signatory_name', 'client_signatory_position',
        'store_signatory_name', 'store_signatory_position', 'received_by_name', 'courier_name', 'bank_name',
        'bank_account_name', 'ccp_first_name', 'ccp_last_name', 'ccp_position', 'role_label', 'location', 'full_name',
    ];

    /**
     * Document data with the stored lower-case names in upper case (rows and lists of rows, one level deep).
     *
     * @param array<string, mixed> $data View data.
     *
     * @return array<string, mixed>
     */
    private static function upperNames(array $data): array
    {
        $row = static function (array $r): array {
            foreach (self::NAME_COLUMNS as $col) {
                if (isset($r[$col]) && is_string($r[$col])) {
                    $r[$col] = up($r[$col]);
                }
            }

            return $r;
        };

        foreach ($data as $key => $value) {
            if (! is_array($value)) {
                continue;
            }

            $data[$key] = array_is_list($value)
                ? array_map(static fn ($v) => is_array($v) ? $row($v) : $v, $value)
                : $row($value);
        }

        return $data;
    }

    private function result(string $view, string $type, int $docId, string $number, array $data, string $filename, bool $verify = true): array
    {
        $config  = config(Documents::class);
        $profile = (new CompanyProfileModel())->getProfile() ?? [];
        $logo    = ! empty($profile['logo_path']) ? Pdf::imageDataUri(WRITEPATH . 'uploads/' . $profile['logo_path']) : null;
        $url     = $verify ? $this->verification->url($type, $docId) : null;
        $company = $profile['company_name'] ?? 'Warung Sahabat';

        return [
            'view'     => $view,
            'data'     => self::upperNames($data) + [
                'number'    => $number,
                'company'   => $profile + ['company_name' => $company],
                'logo'      => $logo ?? Pdf::imageDataUri(FCPATH . $config->defaultStoreLogo),
                'groupName' => $config->groupName,
                'groupLogo' => Pdf::imageDataUri(FCPATH . $config->groupLogo),
                'verifyUrl' => $url,
                'qr'        => $url !== null ? DocumentVerification::qrDataUri($url) : null,
                // Short code under the QR, typed on the public page GET verify (host without scheme, e.g. "invoice.example.id/verify").
                'verifyCode' => $url !== null ? DocumentVerification::formatCode($this->verification->codeFor($type, $docId)) : null,
                'verifyPage' => $url !== null ? (string) preg_replace('#^https?://#', '', site_url('verify')) : null,
                'place'     => $profile['document_city'] ?? '',
            ],
            // The state is part of the name, so a saved draft never has the name of the final document.
            'filename' => $filename . (! empty($data['watermark']) ? ' ' . $data['watermark'] : ''),
            'footer'   => $company . ' · bagian dari grup ' . $config->groupName . ' · ' . $number,
        ];
    }
}
