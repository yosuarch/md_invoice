<?php

declare(strict_types=1);

namespace App\Models;

/**
 * goods_receipt: goods received for a purchase order (App\Services\PurchaseOrderService::receive()); delivery_note_id =
 * recorded from our delivered note / BAST when the vendor delivered directly to the school.
 */
class GoodsReceiptModel extends BaseModel
{
    protected $table           = 'goods_receipt';
    protected array $lowercase = ['received_by_name'];
    protected $allowedFields   = ['purchase_order_id', 'delivery_note_id', 'received_on', 'received_by_name', 'note', 'created_by'];
    protected array $nullable  = ['delivery_note_id', 'received_by_name', 'note', 'created_by'];

    protected $validationRules = [
        'purchase_order_id' => 'required|is_natural_no_zero',
        'received_on'       => 'required|valid_date[Y-m-d]',
        'received_by_name'  => 'permit_empty|max_length[128]',
        'note'              => 'permit_empty|max_length[2000]',
    ];

    /**
     * Receipts of a PO with their lines, newest first.
     *
     * @param int $poId PO id.
     *
     * @return list<array<string, mixed>> Rows + 'lines' (title, quantity, unit_code).
     */
    public function forOrder(int $poId): array
    {
        $rows = $this->select('goods_receipt.*, users.username, users.full_name')
            ->join('users', 'users.id = goods_receipt.created_by', 'left')
            ->where('purchase_order_id', $poId)->orderBy('goods_receipt.id', 'DESC')->findAll();

        foreach ($rows as &$row) {
            $row['lines'] = db_connect()->table('goods_receipt_item gi')
                ->select('gi.quantity, i.item_title, i.unit_code')
                ->join('purchase_order_item i', 'i.id = gi.purchase_order_item_id')
                ->where('gi.goods_receipt_id', $row['id'])->where('gi.deleted_at', null)
                ->orderBy('gi.id')->get()->getResultArray();
        }

        return $rows;
    }
}
