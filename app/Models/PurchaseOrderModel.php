<?php

declare(strict_types=1);

namespace App\Models;

/**
 * purchase_order: orders to vendors. Created and changed through App\Services\PurchaseOrderService
 * (drafts hold a DRAFT-<random> placeholder number; the PO number is assigned when sent).
 */
class PurchaseOrderModel extends BaseModel
{
    public const STATUSES = ['DRAFT', 'SENT', 'PARTIALLY_RECEIVED', 'RECEIVED', 'CANCELLED'];

    protected $table          = 'purchase_order';
    protected array $lowercase = ['confirmed_by_name'];
    protected $allowedFields  = [
        'po_number', 'vendor_id', 'contract_id', 'proposal_id', 'delivery_note_id', 'order_date', 'expected_date', 'ship_to', 'ship_address', 'status',
        'subtotal', 'dpp_total', 'tax_total', 'grand_total', 'vendor_reference', 'vendor_tax_invoice_number', 'notes',
        'sent_at', 'confirmed_at', 'confirmed_by_name', 'confirmed_date', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'created_by',
    ];
    protected array $nullable = ['contract_id', 'proposal_id', 'delivery_note_id', 'expected_date', 'ship_address', 'vendor_reference', 'vendor_tax_invoice_number', 'notes', 'sent_at', 'confirmed_at', 'confirmed_by_name', 'confirmed_date', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'created_by'];
    protected array $referencedBy = ['goods_receipt' => 'purchase_order_id'];

    protected $validationRules = [
        'po_number'     => 'required|max_length[32]|is_unique[purchase_order.po_number,id,{id}]',
        'vendor_id'     => 'required|is_natural_no_zero|is_not_unique[vendor_list.id]',
        'proposal_id'   => 'permit_empty|is_natural_no_zero|is_not_unique[client_proposal_list.id]',
        'delivery_note_id' => 'permit_empty|is_natural_no_zero|is_not_unique[delivery_note.id]',
        'order_date'    => 'required|valid_date[Y-m-d]',
        'expected_date' => 'permit_empty|valid_date[Y-m-d]',
        'ship_to'       => 'required|in_list[STORE,CUSTOMER]',
        'ship_address'  => 'permit_empty|max_length[1000]',
        'status'        => 'required|in_list[DRAFT,SENT,PARTIALLY_RECEIVED,RECEIVED,CANCELLED]',
        'vendor_reference' => 'permit_empty|max_length[64]',
        'vendor_tax_invoice_number' => 'permit_empty|max_length[64]',
        'notes'         => 'permit_empty|max_length[5000]',
        'confirmed_by_name' => 'permit_empty|max_length[128]',
        'confirmed_date'    => 'permit_empty|valid_date[Y-m-d]',
    ];

    /**
     * Query with vendor and proposal.
     *
     * @return $this
     */
    public function withDetails(): self
    {
        return $this->select('purchase_order.*, vendor_list.vd_name, vendor_list.npwp AS vendor_npwp, vendor_list.is_pkp AS vendor_is_pkp,'
            . ' vendor_list.address AS vendor_address, vendor_list.district AS vendor_district, vendor_list.city AS vendor_city, vendor_list.province AS vendor_province,'
            . ' vendor_list.phone AS vendor_phone, vendor_list.whatsapp AS vendor_whatsapp, vendor_list.email AS vendor_email, vendor_list.contact_name AS vendor_contact,'
            . ' client_proposal_list.cpl_id AS proposal_number, client_proposal_list.cpl_proposal_title AS proposal_title,'
            . ' customer_list.cl_organization_name AS customer_name, delivery_note.delivery_number')
            ->join('vendor_list', 'vendor_list.id = purchase_order.vendor_id')
            ->join('delivery_note', 'delivery_note.id = purchase_order.delivery_note_id', 'left')
            ->join('client_proposal_list', 'client_proposal_list.id = purchase_order.proposal_id', 'left')
            ->join('customer_list', 'customer_list.id = client_proposal_list.customer_id', 'left');
    }

    /**
     * List query with filters.
     *
     * @param array{q?: string, status?: string, vendor?: string, proposal?: string, delivery?: string} $filters status: a STATUSES code, open,
     *        awaiting (sent, not confirmed by the vendor) or late (open and past the promised / expected date).
     *
     * @return $this
     */
    public function search(array $filters): self
    {
        $this->withDetails()->orderBy('purchase_order.id', 'DESC');
        $q = trim((string) ($filters['q'] ?? ''));

        if ($q !== '') {
            $this->groupStart()->like('purchase_order.po_number', $q)->orLike('vendor_list.vd_name', $q)
                ->orLike('client_proposal_list.cpl_id', $q)->orLike('customer_list.cl_organization_name', $q)->orLike('delivery_note.delivery_number', $q)->groupEnd();
        }

        $status = (string) ($filters['status'] ?? '');

        if ($status === 'open') {
            $this->whereIn('purchase_order.status', ['SENT', 'PARTIALLY_RECEIVED']);
        } elseif ($status === 'awaiting') {
            $this->whereIn('purchase_order.status', ['SENT', 'PARTIALLY_RECEIVED'])->where('purchase_order.confirmed_at', null);
        } elseif ($status === 'late') {
            $this->whereIn('purchase_order.status', ['SENT', 'PARTIALLY_RECEIVED'])
                ->where("COALESCE(purchase_order.confirmed_date, purchase_order.expected_date) < '" . date('Y-m-d') . "'", null, false);
        } elseif (in_array($status, self::STATUSES, true)) {
            $this->where('purchase_order.status', $status);
        }

        if ((int) ($filters['vendor'] ?? 0) > 0) {
            $this->where('purchase_order.vendor_id', (int) $filters['vendor']);
        }

        if ((int) ($filters['delivery'] ?? 0) > 0) {
            $this->where('purchase_order.delivery_note_id', (int) $filters['delivery']);
        }

        if ((int) ($filters['proposal'] ?? 0) > 0) {
            $this->where('purchase_order.proposal_id', (int) $filters['proposal']);
        }

        return $this;
    }

    /**
     * Number to show: the PO number, or "Draft #id".
     *
     * @param array<string, mixed> $po PO row.
     *
     * @return string
     */
    public static function displayNumber(array $po): string
    {
        return str_starts_with((string) $po['po_number'], 'DRAFT-') ? lang('Purchases.draftNumber', [$po['id']]) : (string) $po['po_number'];
    }
}
