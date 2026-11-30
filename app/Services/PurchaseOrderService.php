<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GoodsReceiptItemModel;
use App\Models\GoodsReceiptModel;
use App\Models\ProductModel;
use App\Models\ProductVendorModel;
use App\Models\ProposalItemModel;
use App\Models\PurchaseOrderItemModel;
use App\Models\PurchaseOrderModel;
use App\Models\TaxRateModel;
use App\Models\VendorModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Purchase orders to vendors (Warung Sahabat buys the items of a school order, "back-to-back"):
 * - draft (placeholder number DRAFT-<random>, editable) → sent (PO number from document_sequence, locked) →
 *   partly received / received (goods receipts) or cancelled (with a reason, only while nothing was received);
 * - createForDelivery(): drafts per vendor and delivery from the vendor splits of a delivery note (linked to the note
 *   and its lines; agreed contract price, else the cost price of the vendor's product source);
 * - product sources (product_vendor): cost per vendor, one preferred source per product / variant.
 * Lines are excl. tax (price_base EXCL); the vendor's PPN only when the vendor is PKP. Cost data is internal.
 */
final class PurchaseOrderService
{
    public const DRAFT_PREFIX = 'DRAFT-';

    /** Header fields accepted from the form. */
    public const HEADER_FIELDS = ['vendor_id', 'contract_id', 'proposal_id', 'expected_date', 'ship_to', 'ship_address', 'vendor_reference', 'vendor_tax_invoice_number', 'notes'];

    /** Line fields accepted from the form. */
    public const ITEM_FIELDS = ['id', 'product_id', 'variant_id', 'proposal_item_id', 'item_title', 'item_description', 'quantity', 'unit_price', 'tax_code'];

    public function __construct(
        private readonly PurchaseOrderModel $orders = new PurchaseOrderModel(),
        private readonly PurchaseOrderItemModel $items = new PurchaseOrderItemModel(),
    ) {
    }

    /**
     * Create a draft PO.
     *
     * @param array<string, mixed>       $header HEADER_FIELDS.
     * @param list<array<string, mixed>> $rows   Posted lines (ITEM_FIELDS).
     * @param int                        $userId Creating user.
     *
     * @return int PO id.
     *
     * @throws ValidationFailed
     */
    public function create(array $header, array $rows, int $userId): int
    {
        $link   = (int) ($header['delivery_note_id'] ?? 0); // set by createForDelivery() only, never from the form
        $header = $this->cleanHeader($header) + ['delivery_note_id' => $link > 0 ? $link : null];
        $lines  = $this->prepareLines($rows, [], (int) $header['vendor_id']);
        $this->checkContract($header, $lines);

        return Transaction::run(function () use ($header, $lines, $userId): int {
            $totals = DocumentTotals::calculate($lines);
            $id     = $this->orders->insert($header + [
                'po_number'  => self::DRAFT_PREFIX . bin2hex(random_bytes(8)),
                'order_date' => date('Y-m-d'),
                'status'     => 'DRAFT',
                'created_by' => $userId,
            ] + self::headerTotals($totals));

            if ($id === false) {
                throw new ValidationFailed($this->orders->errors());
            }

            $this->syncLines((int) $id, $lines, $totals, []);

            return (int) $id;
        });
    }

    /**
     * Update a draft PO.
     *
     * @param int                        $id     PO id.
     * @param array<string, mixed>       $header HEADER_FIELDS.
     * @param list<array<string, mixed>> $rows   Posted lines.
     *
     * @return void
     *
     * @throws ValidationFailed
     * @throws RuntimeException When the PO is not a draft.
     */
    public function update(int $id, array $header, array $rows): void
    {
        $header   = $this->cleanHeader($header);
        $existing = [];

        foreach ($this->items->where('purchase_order_id', $id)->findAll() as $row) {
            $existing[(int) $row['id']] = $row;
        }

        $lines = $this->prepareLines($rows, $existing, (int) $header['vendor_id']);
        $this->checkContract($header, $lines);

        Transaction::run(function (BaseConnection $db) use ($id, $header, $lines, $existing): void {
            if ($this->lock($db, $id)['status'] !== 'DRAFT') {
                throw new RuntimeException(lang('Purchases.lockedNotDraft'));
            }

            $totals = DocumentTotals::calculate($lines);

            if (! $this->orders->update($id, $header + self::headerTotals($totals) + ['id' => $id])) {
                throw new ValidationFailed($this->orders->errors());
            }

            $this->syncLines($id, $lines, $totals, $existing);
        });
    }

    /**
     * Delete a draft PO (soft delete with its lines).
     *
     * @param int $id PO id.
     *
     * @return void
     */
    public function deleteDraft(int $id): void
    {
        Transaction::run(function (BaseConnection $db) use ($id): void {
            if ($this->lock($db, $id)['status'] !== 'DRAFT') {
                throw new RuntimeException(lang('Purchases.lockedNotDraft'));
            }

            foreach ($this->items->where('purchase_order_id', $id)->findAll() as $line) {
                $this->items->delete((int) $line['id']);
            }

            $this->orders->delete($id);
        });
    }

    /**
     * Send a draft: assigns the PO number and locks the order.
     *
     * @param int  $id          PO id.
     * @param int  $userId      Current user.
     * @param bool $updateCosts Also store the PO prices as the vendor's current cost (product sources).
     *
     * @return string PO number.
     */
    public function send(int $id, int $userId, bool $updateCosts = true): string
    {
        return Transaction::run(function (BaseConnection $db) use ($id, $updateCosts): string {
            $po = $this->lock($db, $id);

            if ($po['status'] !== 'DRAFT') {
                throw new RuntimeException(lang('Purchases.lockedNotDraft'));
            }

            if ($this->items->where('purchase_order_id', $id)->countAllResults() === 0) {
                throw new RuntimeException(lang('Purchases.noLines'));
            }

            $vendor = (new VendorModel())->find((int) $po['vendor_id']);

            if ($vendor === null || ! $vendor['is_active']) {
                throw new RuntimeException(lang('Purchases.vendorInactive'));
            }

            if (! empty($po['contract_id'])) {
                $contracts = new ContractService();
                $contracts->assertPo((int) $po['contract_id'], $id, (int) $po['vendor_id'], (string) $po['grand_total']);
                $priceErrors = $contracts->priceErrors((int) $po['contract_id'], $this->items->where('purchase_order_id', $id)->orderBy('id')->findAll());

                if ($priceErrors !== []) {
                    throw new RuntimeException(implode(' ', $priceErrors));
                }
            }

            $today  = date('Y-m-d');
            $number = (new DocumentSequence())->next('PO');
            $this->orders->update($id, ['id' => $id, 'po_number' => $number, 'order_date' => $today, 'status' => 'SENT', 'sent_at' => date('Y-m-d H:i:s')]);

            if ($updateCosts) {
                $this->recordCosts((int) $po['vendor_id'], $this->items->where('purchase_order_id', $id)->findAll(), $today);
            }

            return $number;
        });
    }

    /**
     * Record that the vendor confirmed a sent PO: who confirmed, the delivery date it promised and its reference.
     * Can be repeated (a new promise replaces the old one; the audit log keeps the history).
     *
     * @param int                  $id     PO id.
     * @param array<string, mixed> $data   confirmed_by_name, confirmed_date (Y-m-d, not before the order date), vendor_reference.
     * @param int                  $userId Current user.
     *
     * @return void
     *
     * @throws ValidationFailed
     */
    public function confirm(int $id, array $data, int $userId): void
    {
        $date      = trim((string) ($data['confirmed_date'] ?? ''));
        $by        = trim((string) ($data['confirmed_by_name'] ?? ''));
        $reference = trim((string) ($data['vendor_reference'] ?? ''));
        $parsed    = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new ValidationFailed(['confirmed_date' => lang('Purchases.confirmDateInvalid')]);
        }

        Transaction::run(function (BaseConnection $db) use ($id, $date, $by, $reference): void {
            $po = $this->lock($db, $id);

            if (! in_array($po['status'], ['SENT', 'PARTIALLY_RECEIVED'], true)) {
                throw new RuntimeException(lang('Purchases.confirmOnlySent'));
            }

            if ($date < $po['order_date']) {
                throw new ValidationFailed(['confirmed_date' => lang('Purchases.confirmDateInvalid')]);
            }

            $update = ['id' => $id, 'confirmed_at' => date('Y-m-d H:i:s'), 'confirmed_by_name' => mb_substr($by, 0, 128), 'confirmed_date' => $date];

            if ($reference !== '') {
                $update['vendor_reference'] = mb_substr($reference, 0, 64);
            }

            if (! $this->orders->update($id, $update)) {
                throw new ValidationFailed($this->orders->errors());
            }
        });
    }

    /**
     * Date the goods are due: the date the vendor promised, else the expected date of the PO.
     *
     * @param array<string, mixed> $po PO row.
     *
     * @return string|null Y-m-d.
     */
    public static function dueDate(array $po): ?string
    {
        return ($po['confirmed_date'] ?? null) ?: (($po['expected_date'] ?? null) ?: null);
    }

    /**
     * Whether a source's quoted price has expired on a day.
     *
     * @param array<string, mixed> $source product_vendor row.
     * @param string               $today  Y-m-d.
     *
     * @return bool
     */
    public static function sourceExpired(array $source, string $today): bool
    {
        return ! empty($source['valid_until']) && $source['valid_until'] < $today;
    }

    /**
     * WhatsApp message to the vendor for a sent PO (always Indonesian, like the printed documents).
     *
     * @param array<string, mixed> $po      PO row with vd_name / vendor_contact (withDetails()).
     * @param string               $company Store name.
     *
     * @return string
     */
    public static function whatsappMessage(array $po, string $company): string
    {
        $due   = self::dueDate($po);
        $total = (string) $po['grand_total'];

        return lang('Purchases.waMessage', [
            up((string) (($po['vendor_contact'] ?? '') ?: ($po['vd_name'] ?? ''))),
            (string) $po['po_number'],
            format_idr($total, bccomp($total, bcadd($total, '0', 0), 2) === 0 ? 0 : 2),
            $due !== null ? format_date_id($due) : '-',
            up($company),
        ], 'id');
    }

    /**
     * wa.me link with the PO message, or null when the vendor has no WhatsApp number.
     *
     * @param array<string, mixed> $po      PO row (withDetails()).
     * @param string               $company Store name.
     *
     * @return string|null
     */
    public static function whatsappUrl(array $po, string $company): ?string
    {
        $base = empty($po['vendor_whatsapp']) ? null : \App\Models\ContactPersonModel::whatsappUrl($po['vendor_phone'] ?? null);

        return $base === null ? null : $base . '?text=' . rawurlencode(self::whatsappMessage($po, $company));
    }

    /**
     * Cancel a PO that has no goods received.
     *
     * @param int    $id     PO id.
     * @param string $reason Reason (required).
     * @param int    $userId Current user.
     *
     * @return void
     */
    public function cancel(int $id, string $reason, int $userId): void
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new ValidationFailed(['reason' => lang('Messages.enterReason')]);
        }

        Transaction::run(function (BaseConnection $db) use ($id, $reason, $userId): void {
            $po = $this->lock($db, $id);

            if ($po['status'] !== 'SENT') {
                throw new RuntimeException(lang('Purchases.cancelOnlySent'));
            }

            $this->orders->update($id, ['status' => 'CANCELLED', 'cancelled_at' => date('Y-m-d H:i:s'), 'cancelled_by' => $userId, 'cancel_reason' => mb_substr($reason, 0, 2000)]);
        });
    }

    /**
     * Record goods received (partial deliveries allowed).
     *
     * @param int                    $id       PO id.
     * @param array<int|string, mixed> $quantities PO line id => quantity received now.
     * @param string                 $date     Received on (Y-m-d, not in the future, not before the order date).
     * @param string                 $by       Received by (name, optional).
     * @param string                 $note     Note (optional).
     * @param int                    $userId   Current user.
     * @param int|null               $deliveryNoteId Our delivered note the receipt is taken from (vendor delivered directly).
     *
     * @return int Receipt id.
     *
     * @throws ValidationFailed
     */
    public function receive(int $id, array $quantities, string $date, string $by, string $note, int $userId, ?int $deliveryNoteId = null): int
    {
        return Transaction::run(function (BaseConnection $db) use ($id, $quantities, $date, $by, $note, $userId, $deliveryNoteId): int {
            $po = $this->lock($db, $id);

            if (! in_array($po['status'], ['SENT', 'PARTIALLY_RECEIVED'], true)) {
                throw new RuntimeException(lang('Purchases.receiveOnlyOpen'));
            }

            if (strtotime($date) === false || $date > date('Y-m-d') || $date < $po['order_date']) {
                throw new ValidationFailed(['received_on' => lang('Purchases.receiveDateInvalid')]);
            }

            $lines  = [];
            $errors = [];

            foreach ($this->items->forOrder($id) as $i => $line) {
                $qty = trim((string) ($quantities[$line['id']] ?? ''));

                if ($qty === '' || bccomp($qty === '' ? '0' : $qty, '0', 3) === 0) {
                    continue;
                }

                $open = bcsub((string) $line['quantity'], (string) $line['received_qty'], 3);

                if (! is_numeric($qty) || bccomp($qty, '0', 3) < 0 || bccomp($qty, $open, 3) > 0) {
                    $errors['qty.' . $line['id']] = lang('Messages.line', [$i + 1, lang('Purchases.receiveTooMuch', [format_qty($open)])]);

                    continue;
                }

                $lines[(int) $line['id']] = $qty;
            }

            if ($errors !== []) {
                throw new ValidationFailed($errors);
            }

            if ($lines === []) {
                throw new ValidationFailed(['qty' => lang('Purchases.receiveNothing')]);
            }

            $receipts = new GoodsReceiptModel();
            $receipt  = $receipts->insert(['purchase_order_id' => $id, 'delivery_note_id' => $deliveryNoteId, 'received_on' => $date, 'received_by_name' => $by, 'note' => $note, 'created_by' => $userId]);

            if ($receipt === false) {
                throw new ValidationFailed($receipts->errors());
            }

            $receiptItems = new GoodsReceiptItemModel();

            foreach ($lines as $lineId => $qty) {
                $receiptItems->insert(['goods_receipt_id' => $receipt, 'purchase_order_item_id' => $lineId, 'quantity' => $qty]);
            }

            $this->orders->update($id, ['status' => self::receivedStatus($this->items->forOrder($id))]);

            return (int) $receipt;
        });
    }

    /**
     * Status after a receipt: RECEIVED when every line is fully received, else PARTIALLY_RECEIVED.
     *
     * @param list<array{quantity: string, received_qty: string}> $lines PO lines with received quantities.
     *
     * @return string
     */
    public static function receivedStatus(array $lines): string
    {
        $any = false;
        $all = true;

        foreach ($lines as $line) {
            $any = $any || bccomp((string) $line['received_qty'], '0', 3) > 0;
            $all = $all && bccomp((string) $line['received_qty'], (string) $line['quantity'], 3) >= 0;
        }

        return $all && $any ? 'RECEIVED' : ($any ? 'PARTIALLY_RECEIVED' : 'SENT');
    }

    /**
     * Draft POs for a delivery note's vendor splits, one draft per vendor and delivery (to our store, or direct to the
     * school at the note's shipping address). Called by DeliveryService::create() inside its transaction.
     *
     * @param int                                 $noteId Delivery note id (just created).
     * @param array<string, list<array<string, mixed>>> $groups groupKey() => rows: invoice_item (array), delivery_note_item_id,
     *                                                    quantity (DeliveryService::groupSplits()).
     * @param int                                 $userId Creating user.
     *
     * @return list<int> New PO ids.
     */
    public function createForDelivery(int $noteId, array $groups, int $userId): array
    {
        if ($groups === []) {
            return [];
        }

        $note = db_connect()->query('SELECT d.id, d.invoice_id, d.shipping_address, i.proposal_id, c.cl_organization_name AS customer_name FROM delivery_note d'
            . ' JOIN invoice i ON i.id = d.invoice_id JOIN customer_list c ON c.id = i.customer_id WHERE d.id = ?', [$noteId])->getRowArray()
            ?? throw new RuntimeException(lang('Messages.notFoundDelivery'));
        $mapped = $note['proposal_id'] !== null ? self::mapProposalItems(
            (new \App\Models\InvoiceItemModel())->where('invoice_id', $note['invoice_id'])->orderBy('id')->findAll(),
            (new ProposalItemModel())->where('proposal_id', $note['proposal_id'])->orderBy('id')->findAll(),
        ) : [];

        return Transaction::run(function () use ($groups, $note, $mapped, $userId, $noteId): array {
            $ids       = [];
            $sources   = new ProductVendorModel();
            $contracts = new ContractService();

            foreach ($groups as $key => $rows) {
                [$vendorId, $shipTo] = explode(':', $key);
                $vendorId            = (int) $vendorId;
                $contract            = $contracts->autoContract('VENDOR', $vendorId);
                $agreed              = $contract !== null ? (new \App\Models\ContractPriceModel())->priceMap((int) $contract['id']) : [];
                $lines               = [];

                foreach ($rows as $row) {
                    $item   = $row['invoice_item'];
                    $source = $sources->where(['product_id' => $item['product_id'], 'variant_key' => (int) ($item['variant_id'] ?? 0), 'vendor_id' => $vendorId])->first()
                        ?? $sources->where(['product_id' => $item['product_id'], 'variant_key' => 0, 'vendor_id' => $vendorId])->first();
                    $lines[] = [
                        'product_id'            => $item['product_id'],
                        'variant_id'            => $item['variant_id'],
                        'proposal_item_id'      => $mapped[(int) $item['id']] ?? null,
                        'delivery_note_item_id' => $row['delivery_note_item_id'],
                        'item_title'            => $item['item_title'],
                        'item_description'      => $item['item_description'] ?? null,
                        'quantity'              => $row['quantity'],
                        'unit_price'            => ContractService::agreedPrice($agreed, (int) $item['product_id'], isset($item['variant_id']) ? (int) $item['variant_id'] : null) ?? $source['cost_price'] ?? '0',
                        'tax_code'              => null,
                    ];
                }

                $header = ['vendor_id' => $vendorId, 'contract_id' => $contract['id'] ?? null, 'proposal_id' => $note['proposal_id'], 'delivery_note_id' => $noteId, 'ship_to' => $shipTo];

                if ($shipTo === 'CUSTOMER') {
                    $header['ship_address'] = $note['shipping_address'];
                    $header['notes']        = lang('Purchases.directNote', [up((string) $note['customer_name'])], 'id');
                }

                $ids[] = $this->create($header, $lines, $userId);
            }

            return $ids;
        });
    }

    /**
     * Vendor sources of a product / variant for the delivery split: active vendors, variant-specific first, sorted by
     * sortSources() (preferred, then valid quotes by cost, then expired).
     *
     * @param int      $productId Product id.
     * @param int|null $variantId Variant id.
     *
     * @return list<array<string, mixed>> vendor_id, vd_name, cost_price, lead_time_days, valid_until, is_preferred, variant_key, expired.
     */
    public function sourcesFor(int $productId, ?int $variantId): array
    {
        $today = date('Y-m-d');
        $rows  = db_connect()->table('product_vendor pv')
            ->select('pv.vendor_id, v.vd_name, pv.cost_price, pv.lead_time_days, pv.valid_until, pv.is_preferred, pv.variant_key')
            ->join('vendor_list v', 'v.id = pv.vendor_id')
            ->where('pv.product_id', $productId)->whereIn('pv.variant_key', [(int) ($variantId ?? 0), 0])
            ->where('v.is_active', 1)->where('v.deleted_at', null)
            ->orderBy('pv.variant_key', 'DESC')
            ->get()->getResultArray();
        $seen = [];
        $out  = [];

        foreach ($rows as $r) { // a variant source wins over the product source of the same vendor
            if (isset($seen[(int) $r['vendor_id']])) {
                continue;
            }

            $seen[(int) $r['vendor_id']] = true;
            $out[]                       = $r + ['expired' => self::sourceExpired($r, $today)];
        }

        return self::sortSources($out);
    }

    /**
     * Match the lines of an invoice to the proposal lines they were copied from: same product and variant, in line order,
     * each proposal line used once.
     *
     * @param list<array<string, mixed>> $invoiceItems  All lines of the invoice: id, product_id, variant_id (in line order).
     * @param list<array<string, mixed>> $proposalLines Lines of its proposal: id, product_id, variant_id (in line order).
     *
     * @return array<int, int> Invoice line id => proposal line id (unmatched lines left out).
     */
    public static function mapProposalItems(array $invoiceItems, array $proposalLines): array
    {
        $pool = [];

        foreach ($proposalLines as $p) {
            $pool[(int) $p['product_id'] . ':' . (int) ($p['variant_id'] ?? 0)][] = (int) $p['id'];
        }

        $out = [];

        foreach ($invoiceItems as $item) {
            $key = (int) $item['product_id'] . ':' . (int) ($item['variant_id'] ?? 0);

            if (! empty($pool[$key])) {
                $out[(int) $item['id']] = array_shift($pool[$key]);
            }
        }

        return $out;
    }

    /**
     * Create or update a product source (cost per vendor). Marking one preferred clears the others of the product / variant.
     *
     * @param int                  $productId Product id.
     * @param int|null             $sourceId  Source id (null = new).
     * @param array<string, mixed> $data      vendor_id, variant_id, vendor_sku, cost_price, lead_time_days, quoted_on, valid_until, is_preferred.
     *
     * @return void
     *
     * @throws ValidationFailed
     */
    public function saveSource(int $productId, ?int $sourceId, array $data): void
    {
        $model = new ProductVendorModel();
        $data  = array_intersect_key($data, array_flip(['vendor_id', 'variant_id', 'vendor_sku', 'cost_price', 'lead_time_days', 'quoted_on', 'valid_until', 'is_preferred']));
        $data['product_id']  = $productId;
        $data['variant_id']  = (int) ($data['variant_id'] ?? 0) ?: null;
        $data['variant_key'] = (int) ($data['variant_id'] ?? 0);

        if (! empty($data['quoted_on']) && ! empty($data['valid_until']) && $data['valid_until'] < $data['quoted_on']) {
            throw new ValidationFailed(['valid_until' => lang('Vendors.validBeforeQuoted')]);
        }

        if ($data['variant_id'] !== null && ! db_connect()->table('product_variant')->where(['id' => $data['variant_id'], 'product_id' => $productId])->countAllResults()) {
            throw new ValidationFailed(['variant_id' => lang('Purchases.variantNotOfProduct')]);
        }

        $dup = $model->where(['product_id' => $productId, 'variant_key' => $data['variant_key'], 'vendor_id' => (int) ($data['vendor_id'] ?? 0)]);

        if ($sourceId !== null) {
            $dup->where('id !=', $sourceId);
        }

        if ($dup->countAllResults() > 0) {
            throw new ValidationFailed(['vendor_id' => lang('Purchases.sourceExists')]);
        }

        Transaction::run(function () use ($model, $productId, $sourceId, $data): void {
            if ((int) ($data['is_preferred'] ?? 0) === 1) {
                foreach ($model->where(['product_id' => $productId, 'variant_key' => $data['variant_key'], 'is_preferred' => 1])->findAll() as $other) {
                    if ((int) $other['id'] !== $sourceId) {
                        $model->update((int) $other['id'], ['is_preferred' => 0]);
                    }
                }
            }

            $ok = $sourceId === null ? $model->insert($data) !== false : $model->update($sourceId, $data);

            if (! $ok) {
                throw new ValidationFailed($model->errors());
            }
        });
    }

    /**
     * Sources of a line, one per vendor (the variant's own source wins over the product's), ordered:
     * preferred first, then valid quotes by cost, then expired quotes by cost.
     *
     * @param list<array<string, mixed>> $sources Rows with vendor_id, cost_price, is_preferred, expired, variant_key.
     *
     * @return list<array<string, mixed>>
     */
    public static function sortSources(array $sources): array
    {
        $byVendor = [];

        foreach ($sources as $s) {
            $v = (int) $s['vendor_id'];

            if (! isset($byVendor[$v]) || (int) $s['variant_key'] > (int) $byVendor[$v]['variant_key']) {
                $byVendor[$v] = $s;
            }
        }

        $list = array_values($byVendor);
        usort($list, static fn (array $a, array $b): int => [(int) ! $a['is_preferred'], (int) $a['expired'], (float) $a['cost_price']]
            <=> [(int) ! $b['is_preferred'], (int) $b['expired'], (float) $b['cost_price']]);

        return $list;
    }

    /**
     * Quantities to receive on a PO drafted from the delivered note: every line linked to a note line, whatever is still open.
     *
     * @param list<array<string, mixed>> $poLines Rows with id, delivery_note_item_id, open.
     *
     * @return array<int, string> PO line id => quantity (only > 0).
     */
    public static function linkedTake(array $poLines): array
    {
        $out = [];

        foreach ($poLines as $line) {
            if ((int) ($line['delivery_note_item_id'] ?? 0) > 0 && bccomp((string) $line['open'], '0', 3) > 0) {
                $out[(int) $line['id']] = bcadd((string) $line['open'], '0', 3);
            }
        }

        return $out;
    }

    /**
     * Spread delivered quantities over open PO lines (in the given order), per product / variant.
     *
     * @param array<string, string>      $delivered "productId:variantId" => quantity delivered.
     * @param list<array<string, mixed>> $poLines   Rows with id, product_id, variant_id, open (quantity still open).
     *
     * @return array<int, string> PO line id => quantity to receive (only > 0).
     */
    public static function allocate(array $delivered, array $poLines): array
    {
        $out = [];

        foreach ($poLines as $line) {
            $key  = (int) $line['product_id'] . ':' . (int) ($line['variant_id'] ?? 0);
            $left = $delivered[$key] ?? '0';

            if (bccomp($left, '0', 3) <= 0 || bccomp((string) $line['open'], '0', 3) <= 0) {
                continue;
            }

            $qty                  = bccomp($left, (string) $line['open'], 3) > 0 ? (string) $line['open'] : $left;
            $out[(int) $line['id']] = bcadd($qty, '0', 3);
            $delivered[$key]      = bcsub($left, $qty, 3);
        }

        return $out;
    }

    /**
     * Group key of a draft created from a proposal: vendor and delivery.
     *
     * @param int    $vendorId Vendor id.
     * @param string $shipTo   STORE | CUSTOMER.
     *
     * @return string
     */
    public static function groupKey(int $vendorId, string $shipTo): string
    {
        return $vendorId . ':' . ($shipTo === 'CUSTOMER' ? 'CUSTOMER' : 'STORE');
    }

    /**
     * Open direct-to-school POs of the order of a delivered note, with the quantities this note delivered.
     * POs that already have a receipt from this note are left out.
     *
     * @param int $deliveryId Delivery note id.
     *
     * @return list<array{po: array<string, mixed>, lines: list<array<string, mixed>>}>
     */
    public function dropshipForDelivery(int $deliveryId): array
    {
        $db   = db_connect();
        $note = $db->query('SELECT d.*, i.proposal_id FROM delivery_note d JOIN invoice i ON i.id = d.invoice_id WHERE d.id = ? AND d.deleted_at IS NULL', [$deliveryId])->getRowArray();

        if ($note === null || $note['delivered_at'] === null || $note['cancelled_at'] !== null) {
            return [];
        }

        $delivered = [];

        foreach ($db->query('SELECT ii.product_id, ii.variant_id, SUM(dni.quantity) AS qty FROM delivery_note_item dni JOIN invoice_item ii ON ii.id = dni.invoice_item_id'
            . ' WHERE dni.delivery_note_id = ? AND dni.deleted_at IS NULL GROUP BY ii.product_id, ii.variant_id', [$deliveryId])->getResultArray() as $r) {
            $delivered[(int) $r['product_id'] . ':' . (int) ($r['variant_id'] ?? 0)] = (string) $r['qty'];
        }

        $out = [];
        // POs drafted from this note first (exact lines), then older direct POs of the order matched by product.
        $pos = $this->orders->withDetails()->where('purchase_order.delivery_note_id', $deliveryId)->where('purchase_order.ship_to', 'CUSTOMER')
            ->whereIn('purchase_order.status', ['SENT', 'PARTIALLY_RECEIVED'])->orderBy('purchase_order.id')->findAll();

        if ($note['proposal_id'] !== null) {
            $pos = [...$pos, ...$this->orders->withDetails()->where('purchase_order.proposal_id', $note['proposal_id'])->where('purchase_order.delivery_note_id', null)
                ->where('purchase_order.ship_to', 'CUSTOMER')->whereIn('purchase_order.status', ['SENT', 'PARTIALLY_RECEIVED'])->orderBy('purchase_order.id')->findAll()];
        }

        foreach ($pos as $po) {
            if ($db->table('goods_receipt')->where(['purchase_order_id' => $po['id'], 'delivery_note_id' => $deliveryId, 'deleted_at' => null])->countAllResults() > 0) {
                continue;
            }

            $lines = array_map(static fn (array $l): array => $l + ['open' => bcsub((string) $l['quantity'], (string) $l['received_qty'], 3)], $this->items->forOrder((int) $po['id']));
            $take  = (int) ($po['delivery_note_id'] ?? 0) === $deliveryId ? self::linkedTake($lines) : self::allocate($delivered, $lines);

            if ($take === []) {
                continue;
            }

            foreach ($take as $lineId => $qty) {
                foreach ($lines as $l) {
                    if ((int) $l['id'] === $lineId) {
                        $key             = (int) $l['product_id'] . ':' . (int) ($l['variant_id'] ?? 0);
                        $delivered[$key] = bcsub($delivered[$key] ?? '0', $qty, 3);
                    }
                }
            }

            $out[] = ['po' => $po, 'lines' => array_values(array_filter(array_map(
                static fn (array $l): ?array => isset($take[(int) $l['id']]) ? ['po_item_id' => (int) $l['id'], 'title' => $l['item_title'], 'unit' => $l['unit_code'], 'qty' => $take[(int) $l['id']]] : null,
                $lines,
            ))), 'note' => $note];
        }

        return $out;
    }

    /**
     * Record the vendor's goods receipt of direct-to-school POs from our delivered note / BAST.
     *
     * @param int $deliveryId Delivery note id (DELIVERED).
     * @param int $userId     Current user.
     *
     * @return list<int> Receipt ids.
     *
     * @throws RuntimeException When there is nothing to record.
     */
    public function receiveFromDelivery(int $deliveryId, int $userId): array
    {
        return Transaction::run(function () use ($deliveryId, $userId): array {
            $groups = $this->dropshipForDelivery($deliveryId);

            if ($groups === []) {
                throw new RuntimeException(lang('Purchases.dropshipNothing'));
            }

            $ids = [];

            foreach ($groups as $g) {
                $note = $g['note'];
                $date = substr((string) $note['delivered_at'], 0, 10);

                if ($date < $g['po']['order_date']) {
                    $date = $g['po']['order_date'];
                }

                $handover = $note['handover_number'] ?: $note['delivery_number'];
                $ids[]    = $this->receive((int) $g['po']['id'], array_column($g['lines'], 'qty', 'po_item_id'), $date,
                    (string) ($note['received_by_name'] ?? ''), lang('Purchases.dropshipNote', [$handover], 'id'), $userId, $deliveryId);
            }

            return $ids;
        });
    }

    /**
     * Store the prices of a sent PO as the vendor's current cost: the matching source (product, variant, vendor) gets
     * the price and today's quote date (an expired validity is cleared); a missing source is created, preferred when
     * the product / variant has no other source. Lines with price 0 are skipped.
     *
     * @param int                        $vendorId Vendor id.
     * @param list<array<string, mixed>> $lines    PO lines.
     * @param string                     $today    Y-m-d.
     *
     * @return void
     */
    private function recordCosts(int $vendorId, array $lines, string $today): void
    {
        $model = new ProductVendorModel();

        foreach ($lines as $line) {
            if (bccomp((string) $line['unit_price'], '0', 6) <= 0) {
                continue;
            }

            $key    = (int) ($line['variant_id'] ?? 0);
            $source = $model->where(['product_id' => (int) $line['product_id'], 'variant_key' => $key, 'vendor_id' => $vendorId])->first();

            if ($source !== null) {
                $update = ['cost_price' => $line['unit_price'], 'quoted_on' => $today];

                if (self::sourceExpired($source, $today)) {
                    $update['valid_until'] = null;
                }

                $model->update((int) $source['id'], $update);

                continue;
            }

            $others = $model->where(['product_id' => (int) $line['product_id'], 'variant_key' => $key])->countAllResults();
            $model->insert([
                'product_id'   => (int) $line['product_id'],
                'variant_id'   => $key ?: null,
                'variant_key'  => $key,
                'vendor_id'    => $vendorId,
                'cost_price'   => $line['unit_price'],
                'quoted_on'    => $today,
                'is_preferred' => $others === 0 ? 1 : 0,
            ]);
        }
    }

    /**
     * Validate posted PO lines.
     *
     * @param list<array<string, mixed>>       $rows     Posted rows.
     * @param array<int, array<string, mixed>> $existing Current lines by id.
     * @param int                              $vendorId Vendor (PPN only when PKP).
     *
     * @return list<array<string, mixed>>
     *
     * @throws ValidationFailed
     */
    private function prepareLines(array $rows, array $existing, int $vendorId): array
    {
        $rows = array_values(array_filter($rows, static fn ($r): bool => is_array($r) && ((int) ($r['id'] ?? 0) > 0 || (int) ($r['product_id'] ?? 0) > 0)));
        $vendor  = $vendorId > 0 ? (new VendorModel())->find($vendorId) : null;
        $taxes   = $vendor !== null && (int) $vendor['is_pkp'] === 1 ? (new TaxRateModel())->validOn(date('Y-m-d')) : [];
        $factors = $taxes !== [] ? (new TaxRateModel())->factorsOn(date('Y-m-d')) : [];
        $newIds  = [];

        foreach ($rows as $row) {
            if (! isset($existing[(int) ($row['id'] ?? 0)])) {
                $newIds[] = (int) $row['product_id'];
            }
        }

        $products = [];

        foreach ((new ProductModel())->lineDefaults(['ids' => array_values(array_unique($newIds))], date('Y-m-d')) as $p) {
            $products[$p['id'] . ':' . (int) $p['variant_id']] = $p;
        }

        $lines  = [];
        $errors = [];

        foreach ($rows as $index => $row) {
            $n    = $index + 1;
            $id   = (int) ($row['id'] ?? 0);
            $base = $existing[$id] ?? null;

            if ($base !== null) {
                $line = ['id' => $id, 'product_id' => (int) $base['product_id'], 'variant_id' => $base['variant_id'], 'proposal_item_id' => $base['proposal_item_id'],
                    'delivery_note_item_id' => $base['delivery_note_item_id'] ?? null,
                    'unit_code' => $base['unit_code'], 'item_type' => $base['item_type'], 'title' => $base['item_title']];
            } else {
                $product = $products[(int) $row['product_id'] . ':' . (int) ($row['variant_id'] ?? 0)] ?? null;

                if ($product === null) {
                    $errors["items.{$n}"] = lang('Messages.line', [$n, lang('Messages.lineSelectProduct')]);

                    continue;
                }

                $line = ['id' => null, 'product_id' => $product['id'], 'variant_id' => $product['variant_id'], 'proposal_item_id' => (int) ($row['proposal_item_id'] ?? 0) ?: null,
                    'delivery_note_item_id' => (int) ($row['delivery_note_item_id'] ?? 0) ?: null,
                    'unit_code' => $product['unit_code'], 'item_type' => $product['item_type'], 'title' => $product['title']];
            }

            $title    = trim((string) ($row['item_title'] ?? '')) ?: $line['title'];
            $quantity = trim((string) ($row['quantity'] ?? ''));
            $price    = trim((string) ($row['unit_price'] ?? ''));
            $code     = trim((string) ($row['tax_code'] ?? ''));

            $error = match (true) {
                mb_strlen($title) > 200                                                        => lang('Messages.lineTitleLong'),
                ! is_numeric($quantity) || bccomp($quantity, '0', 3) <= 0                      => lang('Messages.lineQtyPositive'),
                bccomp($quantity, DocumentLines::MAX_QUANTITY, 3) > 0                          => lang('Messages.lineQtyLarge'),
                ! is_numeric($price) || bccomp($price, '0', 6) < 0 || bccomp($price, DocumentLines::MAX_MONEY, 2) > 0 => lang('Messages.linePrice'),
                $code !== '' && ! isset($taxes[$code])                                          => lang('Messages.lineTaxInvalid'),
                default                                                                         => null,
            };

            if ($error !== null) {
                $errors["items.{$n}"] = lang('Messages.line', [$n, $error]);

                continue;
            }

            unset($line['title']);
            $lines[] = $line + [
                'item_title'       => $title,
                'item_description' => trim((string) ($row['item_description'] ?? '')) ?: null,
                'quantity'         => $quantity,
                'unit_price'       => $price,
                'discount_amount'  => '0',
                'tax_code'         => $code === '' ? null : $code,
                'tax_rate'         => $code === '' ? '0.00' : $taxes[$code],
                'dpp_num'          => $factors[$code]['num'] ?? null,
                'dpp_den'          => $factors[$code]['den'] ?? null,
                'tax_formula'      => $factors[$code]['formula'] ?? null,
                'price_base'       => 'EXCL',
            ];
        }

        if ($vendor === null) {
            $errors['vendor_id'] = lang('Purchases.selectVendor');
        }

        if ($errors !== []) {
            throw new ValidationFailed($errors);
        }

        return $lines;
    }

    /**
     * Store the prepared lines: update kept, insert new, soft-delete removed.
     *
     * @param int                              $poId     PO id.
     * @param list<array<string, mixed>>       $lines    Prepared lines.
     * @param array<string, mixed>             $totals   DocumentTotals result.
     * @param array<int, array<string, mixed>> $existing Current lines by id.
     *
     * @return void
     */
    private function syncLines(int $poId, array $lines, array $totals, array $existing): void
    {
        $kept = [];

        foreach ($lines as $i => $line) {
            $data = ['purchase_order_id' => $poId] + array_intersect_key($line, array_flip([
                'product_id', 'variant_id', 'proposal_item_id', 'delivery_note_item_id', 'item_title', 'item_description', 'unit_code', 'item_type',
                'quantity', 'unit_price', 'discount_amount', 'tax_rate', 'tax_code', 'dpp_num', 'dpp_den', 'tax_formula', 'price_base',
            ])) + ['dpp_amount' => $totals['lines'][$i]['dpp_amount'], 'tax_amount' => $totals['lines'][$i]['tax_amount'], 'line_total' => $totals['lines'][$i]['line_total']];

            if ($line['id'] !== null) {
                $kept[] = $line['id'];
                $this->items->update($line['id'], $data);
            } else {
                $this->items->insert($data);
            }
        }

        foreach (array_diff(array_keys($existing), $kept) as $removed) {
            $this->items->delete($removed);
        }
    }

    /**
     * Header values: only HEADER_FIELDS, trimmed.
     *
     * @param array<string, mixed> $header Raw values.
     *
     * @return array<string, mixed>
     */
    private function cleanHeader(array $header): array
    {
        $clean = [];

        foreach (self::HEADER_FIELDS as $field) {
            $value         = $header[$field] ?? '';
            $clean[$field] = is_string($value) ? trim($value) : $value;
        }

        $clean['ship_to']     = $clean['ship_to'] === 'CUSTOMER' ? 'CUSTOMER' : 'STORE';
        $clean['contract_id'] = (int) $clean['contract_id'] > 0 ? (int) $clean['contract_id'] : null;

        return $clean;
    }

    /**
     * A PO linked to a vendor contract: same vendor, contract active, lines not above the agreed purchase prices.
     *
     * @param array<string, mixed>       $header Clean header.
     * @param list<array<string, mixed>> $lines  Prepared lines.
     *
     * @return void
     *
     * @throws ValidationFailed
     */
    private function checkContract(array $header, array $lines): void
    {
        if ($header['contract_id'] === null) {
            return;
        }

        $contracts = new ContractService();
        $error     = $contracts->poError((int) $header['contract_id'], (int) $header['vendor_id']);
        $errors    = $error !== null ? ['contract_id' => $error] : $contracts->priceErrors((int) $header['contract_id'], $lines);

        if ($errors !== []) {
            throw new ValidationFailed($errors);
        }
    }

    /**
     * Header totals from a DocumentTotals result.
     *
     * @param array<string, mixed> $totals Totals.
     *
     * @return array{subtotal: string, dpp_total: string|null, tax_total: string, grand_total: string}
     */
    private static function headerTotals(array $totals): array
    {
        return ['subtotal' => $totals['subtotal'], 'dpp_total' => $totals['dpp_total'], 'tax_total' => $totals['tax_total'], 'grand_total' => $totals['grand_total']];
    }

    /**
     * Lock the PO row (SELECT ... FOR UPDATE).
     *
     * @param BaseConnection $db Connection in the running transaction.
     * @param int            $id PO id.
     *
     * @return array<string, mixed>
     */
    private function lock(BaseConnection $db, int $id): array
    {
        return $db->query('SELECT * FROM purchase_order WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$id])->getRowArray()
            ?? throw new RuntimeException(lang('Purchases.notFound'));
    }
}
