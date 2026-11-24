<?php

declare(strict_types=1);

namespace App\Models;

/**
 * goods_receipt_item: quantity received per purchase order line.
 */
class GoodsReceiptItemModel extends BaseModel
{
    protected $table         = 'goods_receipt_item';
    protected $allowedFields = ['goods_receipt_id', 'purchase_order_item_id', 'quantity'];
}
