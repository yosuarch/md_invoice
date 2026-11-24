<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Purchasing (Warung Sahabat buys items from vendors for school orders):
 * - vendor_list: suppliers (NPWP, PKP status, bank account);
 * - product_vendor: where a product / variant can be bought, at which cost (excl. tax), one preferred source;
 * - purchase_order (+ _item): PO to a vendor, optionally for a proposal (back-to-back buying), number (PO sequence)
 *   assigned when sent; goods_receipt (+ _item): partial receipts.
 * Cost data is internal (permission costs.view); it never appears on documents for schools.
 */
class AddPurchasing extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'vd_name'             => $this->varchar(150),
            'npwp'                => $this->varchar(32, true),
            'is_pkp'              => $this->flag(0),
            'address'             => ['type' => 'TEXT', 'null' => true],
            'city'                => $this->varchar(100, true),
            'province'            => $this->varchar(100, true),
            'phone'               => $this->varchar(32, true),
            'email'               => $this->varchar(255, true),
            'contact_name'        => $this->varchar(128, true),
            'bank_name'           => $this->varchar(64, true),
            'bank_account_number' => $this->varchar(32, true),
            'bank_account_name'   => $this->varchar(128, true),
            'payment_term_id'     => $this->fk(true),
            'note'                => ['type' => 'TEXT', 'null' => true],
            'is_active'           => $this->flag(1),
        ] + $this->timestamps());
        $this->forge->addKey('vd_name');
        $this->forge->addForeignKey('payment_term_id', 'payment_terms', 'id');
        $this->createStandardTable('vendor_list');

        $this->forge->addField($this->idField() + [
            'product_id'     => $this->fk(),
            'variant_id'     => $this->fk(true),
            'variant_key'    => ['type' => 'INT', 'unsigned' => true, 'null' => false, 'default' => 0],
            'vendor_id'      => $this->fk(),
            'vendor_sku'     => $this->varchar(64, true),
            'cost_price'     => ['type' => 'DECIMAL', 'constraint' => '19,6', 'null' => false],
            'lead_time_days' => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true],
            'is_preferred'   => $this->flag(0),
        ] + $this->timestamps(false));
        $this->forge->addUniqueKey(['product_id', 'variant_key', 'vendor_id']);
        $this->forge->addForeignKey('product_id', 'product_list', 'id', '', 'CASCADE');
        $this->forge->addForeignKey('variant_id', 'product_variant', 'id', '', 'CASCADE');
        $this->forge->addForeignKey('vendor_id', 'vendor_list', 'id');
        $this->createStandardTable('product_vendor');

        $this->forge->addField($this->idField() + [
            'po_number'       => $this->varchar(32),
            'vendor_id'       => $this->fk(),
            'proposal_id'     => $this->fk(true),
            'order_date'      => ['type' => 'DATE', 'null' => false],
            'expected_date'   => ['type' => 'DATE', 'null' => true],
            'ship_to'         => ['type' => 'ENUM', 'constraint' => ['STORE', 'CUSTOMER'], 'null' => false, 'default' => 'STORE'],
            'ship_address'    => ['type' => 'TEXT', 'null' => true],
            'status'          => ['type' => 'ENUM', 'constraint' => ['DRAFT', 'SENT', 'PARTIALLY_RECEIVED', 'RECEIVED', 'CANCELLED'], 'null' => false, 'default' => 'DRAFT'],
            'subtotal'        => $this->money(),
            'tax_total'       => $this->money(),
            'grand_total'     => $this->money(),
            'vendor_reference' => $this->varchar(64, true),
            'vendor_tax_invoice_number' => $this->varchar(64, true),
            'notes'           => ['type' => 'TEXT', 'null' => true],
            'sent_at'         => ['type' => 'DATETIME', 'null' => true],
            'cancelled_at'    => ['type' => 'DATETIME', 'null' => true],
            'cancelled_by'    => $this->fk(true),
            'cancel_reason'   => ['type' => 'TEXT', 'null' => true],
            'created_by'      => $this->fk(true),
        ] + $this->timestamps());
        $this->forge->addUniqueKey('po_number');
        $this->forge->addKey('proposal_id');
        $this->forge->addKey(['status', 'expected_date']);
        $this->forge->addForeignKey('vendor_id', 'vendor_list', 'id');
        $this->forge->addForeignKey('proposal_id', 'client_proposal_list', 'id');
        $this->forge->addForeignKey('cancelled_by', 'users', 'id');
        $this->forge->addForeignKey('created_by', 'users', 'id');
        $this->createStandardTable('purchase_order');

        $this->forge->addField($this->idField() + [
            'purchase_order_id' => $this->fk(),
            'variant_id'        => $this->fk(true),
            'proposal_item_id'  => $this->fk(true),
            'item_description'  => ['type' => 'TEXT', 'null' => true],
            'item_type'         => ['type' => 'ENUM', 'constraint' => ['GOODS', 'SERVICE'], 'null' => false, 'default' => 'GOODS'],
            'tax_code'          => $this->varchar(16, true),
            'price_base'        => ['type' => 'ENUM', 'constraint' => ['EXCL', 'INCL'], 'null' => false, 'default' => 'EXCL'],
        ] + $this->itemLineFields('quantity') + $this->timestamps());
        $this->forge->addKey('purchase_order_id');
        $this->forge->addForeignKey('purchase_order_id', 'purchase_order', 'id', '', 'CASCADE');
        $this->forge->addForeignKey('product_id', 'product_list', 'id');
        $this->forge->addForeignKey('variant_id', 'product_variant', 'id');
        $this->forge->addForeignKey('proposal_item_id', 'client_proposal_item', 'id');
        $this->createStandardTable('purchase_order_item');
        $this->db->query('ALTER TABLE `purchase_order_item` MODIFY `unit_price` DECIMAL(19,6) NOT NULL');

        $this->forge->addField($this->idField() + [
            'purchase_order_id' => $this->fk(),
            'received_on'       => ['type' => 'DATE', 'null' => false],
            'received_by_name'  => $this->varchar(128, true),
            'note'              => ['type' => 'TEXT', 'null' => true],
            'created_by'        => $this->fk(true),
        ] + $this->timestamps());
        $this->forge->addKey('purchase_order_id');
        $this->forge->addForeignKey('purchase_order_id', 'purchase_order', 'id');
        $this->forge->addForeignKey('created_by', 'users', 'id');
        $this->createStandardTable('goods_receipt');

        $this->forge->addField($this->idField() + [
            'goods_receipt_id'       => $this->fk(),
            'purchase_order_item_id' => $this->fk(),
            'quantity'               => $this->quantity(),
        ] + $this->timestamps());
        $this->forge->addForeignKey('goods_receipt_id', 'goods_receipt', 'id', '', 'CASCADE');
        $this->forge->addForeignKey('purchase_order_item_id', 'purchase_order_item', 'id');
        $this->createStandardTable('goods_receipt_item');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        foreach (['goods_receipt_item', 'goods_receipt', 'purchase_order_item', 'purchase_order', 'product_vendor', 'vendor_list'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
