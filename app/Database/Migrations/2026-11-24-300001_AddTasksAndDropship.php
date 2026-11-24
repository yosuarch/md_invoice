<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;
use RuntimeException;

/**
 * Tasks and dropship receipts:
 * - crm_activity.customer_id nullable (NULL = personal task, not tied to a school), type TASK, priority NORMAL / HIGH;
 * - goods_receipt.delivery_note_id: the receipt was recorded from our delivered note / BAST (vendor delivered
 *   directly to the school); one receipt per PO and note.
 */
class AddTasksAndDropship extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->db->query('ALTER TABLE `crm_activity` MODIFY `customer_id` INT UNSIGNED NULL');
        $this->db->query("ALTER TABLE `crm_activity` MODIFY `activity_type` ENUM('CALL','VISIT','WHATSAPP','EMAIL','MEETING','NOTE','TASK') NOT NULL DEFAULT 'CALL'");
        $this->forge->addColumn('crm_activity', [
            'priority' => ['type' => 'ENUM', 'constraint' => ['NORMAL', 'HIGH'], 'null' => false, 'default' => 'NORMAL', 'after' => 'subject'],
        ]);

        $this->forge->addColumn('goods_receipt', [
            'delivery_note_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'purchase_order_id'],
        ]);
        $this->db->query('ALTER TABLE `goods_receipt` ADD INDEX `goods_receipt_delivery_note_id` (`delivery_note_id`)');
        $this->db->query('ALTER TABLE `goods_receipt` ADD CONSTRAINT `goods_receipt_delivery_note_id_foreign` FOREIGN KEY (`delivery_note_id`) REFERENCES `delivery_note` (`id`)');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        if ($this->db->table('crm_activity')->where('customer_id', null)->countAllResults() > 0
            || $this->db->table('crm_activity')->where('activity_type', 'TASK')->countAllResults() > 0) {
            throw new RuntimeException('Personal tasks exist; remove them before rolling back.');
        }

        $this->dropForeignKeyIfExists('goods_receipt', 'goods_receipt_delivery_note_id_foreign');

        if ($this->indexExists('goods_receipt', 'goods_receipt_delivery_note_id')) {
            $this->db->query('ALTER TABLE `goods_receipt` DROP INDEX `goods_receipt_delivery_note_id`');
        }

        $this->forge->dropColumn('goods_receipt', 'delivery_note_id');
        $this->forge->dropColumn('crm_activity', 'priority');
        $this->db->query("ALTER TABLE `crm_activity` MODIFY `activity_type` ENUM('CALL','VISIT','WHATSAPP','EMAIL','MEETING','NOTE') NOT NULL DEFAULT 'CALL'");
        $this->db->query('ALTER TABLE `crm_activity` MODIFY `customer_id` INT UNSIGNED NOT NULL');
    }
}
