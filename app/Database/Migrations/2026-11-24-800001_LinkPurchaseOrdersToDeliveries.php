<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Purchase orders are drafted from the delivery note (vendor split per line):
 * - purchase_order.delivery_note_id: the delivery note the PO supplies;
 * - purchase_order_item.delivery_note_item_id: the delivery note line the PO line supplies (exact dropship receipt).
 */
class LinkPurchaseOrdersToDeliveries extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addColumn('purchase_order', [
            'delivery_note_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'proposal_id'],
        ]);
        $this->db->query('ALTER TABLE `purchase_order` ADD INDEX `purchase_order_delivery_note_id` (`delivery_note_id`)');
        $this->db->query('ALTER TABLE `purchase_order` ADD CONSTRAINT `purchase_order_delivery_note_id_foreign` FOREIGN KEY (`delivery_note_id`) REFERENCES `delivery_note` (`id`)');

        $this->forge->addColumn('purchase_order_item', [
            'delivery_note_item_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'proposal_item_id'],
        ]);
        $this->db->query('ALTER TABLE `purchase_order_item` ADD INDEX `purchase_order_item_delivery_note_item_id` (`delivery_note_item_id`)');
        $this->db->query('ALTER TABLE `purchase_order_item` ADD CONSTRAINT `purchase_order_item_delivery_note_item_id_foreign` FOREIGN KEY (`delivery_note_item_id`) REFERENCES `delivery_note_item` (`id`)');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        foreach (['purchase_order_item' => 'delivery_note_item_id', 'purchase_order' => 'delivery_note_id'] as $table => $column) {
            $this->dropForeignKeyIfExists($table, "{$table}_{$column}_foreign");

            if ($this->indexExists($table, "{$table}_{$column}")) {
                $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$table}_{$column}`");
            }

            $this->forge->dropColumn($table, $column);
        }
    }
}
