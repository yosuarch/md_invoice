<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Simpler contracts with any party:
 * - party_type CUSTOMER (orders = proposals) / VENDOR (orders = purchase orders) / OTHER (free-text party, no orders);
 *   customer_id optional, vendor_id, party_name / _address / _tax_id / _representative;
 * - budget_ceiling optional (no value = no ceiling check);
 * - status APPROVED (numbered, waiting for the signed scan) and EXPIRED (set by contracts:check);
 * - reminder markers (30 days before the end, 80 % / 100 % of the ceiling);
 * - contract_type dropped: a payment schedule (contract_stage rows) replaces the PROJECT type;
 * - purchase_order.contract_id: purchase orders under a vendor contract.
 */
class SimplifyContracts extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addColumn('contract', [
            'party_type'           => ['type' => 'ENUM', 'constraint' => ['CUSTOMER', 'VENDOR', 'OTHER'], 'null' => false, 'default' => 'CUSTOMER', 'after' => 'contract_number'],
            'vendor_id'            => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'customer_id'],
            'party_name'           => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true, 'after' => 'vendor_id'],
            'party_address'        => ['type' => 'TEXT', 'null' => true, 'after' => 'party_name'],
            'party_tax_id'         => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true, 'after' => 'party_address'],
            'party_representative' => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true, 'after' => 'party_tax_id'],
            'reminded_expiry_on'   => ['type' => 'DATE', 'null' => true, 'after' => 'close_reason'],
            'reminded_80_on'       => ['type' => 'DATE', 'null' => true, 'after' => 'reminded_expiry_on'],
            'reminded_100_on'      => ['type' => 'DATE', 'null' => true, 'after' => 'reminded_80_on'],
        ]);
        $this->db->query('ALTER TABLE `contract` MODIFY `customer_id` INT UNSIGNED NULL');
        $this->db->query('ALTER TABLE `contract` MODIFY `budget_ceiling` DECIMAL(15,2) NULL');
        $this->db->query("ALTER TABLE `contract` MODIFY `status` ENUM('DRAFT','APPROVED','ACTIVE','EXPIRED','COMPLETED','TERMINATED') NOT NULL DEFAULT 'DRAFT'");
        $this->db->query('ALTER TABLE `contract` ADD INDEX `contract_vendor_id` (`vendor_id`)');
        $this->db->query('ALTER TABLE `contract` ADD CONSTRAINT `contract_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendor_list` (`id`)');
        $this->forge->dropColumn('contract', 'contract_type');

        $this->forge->addColumn('purchase_order', ['contract_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'proposal_id']]);
        $this->db->query('ALTER TABLE `purchase_order` ADD INDEX `purchase_order_contract_id` (`contract_id`)');
        $this->db->query('ALTER TABLE `purchase_order` ADD CONSTRAINT `purchase_order_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contract` (`id`)');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->dropForeignKeyIfExists('purchase_order', 'purchase_order_contract_id_foreign');

        if ($this->indexExists('purchase_order', 'purchase_order_contract_id')) {
            $this->db->query('ALTER TABLE `purchase_order` DROP INDEX `purchase_order_contract_id`');
        }

        $this->forge->dropColumn('purchase_order', 'contract_id');

        $this->forge->addColumn('contract', [
            'contract_type' => ['type' => 'ENUM', 'constraint' => ['FRAMEWORK', 'PROJECT'], 'null' => false, 'default' => 'FRAMEWORK', 'after' => 'scope_id'],
        ]);
        $this->db->query("UPDATE contract SET contract_type = 'PROJECT' WHERE id IN (SELECT contract_id FROM contract_stage)");
        $this->db->query("UPDATE contract SET status = 'ACTIVE' WHERE status IN ('APPROVED', 'EXPIRED')");
        $this->db->query("ALTER TABLE `contract` MODIFY `status` ENUM('DRAFT','ACTIVE','COMPLETED','TERMINATED') NOT NULL DEFAULT 'DRAFT'");
        $this->dropForeignKeyIfExists('contract', 'contract_vendor_id_foreign');

        if ($this->indexExists('contract', 'contract_vendor_id')) {
            $this->db->query('ALTER TABLE `contract` DROP INDEX `contract_vendor_id`');
        }

        $this->forge->dropColumn('contract', ['party_type', 'vendor_id', 'party_name', 'party_address', 'party_tax_id', 'party_representative', 'reminded_expiry_on', 'reminded_80_on', 'reminded_100_on']);
    }
}
