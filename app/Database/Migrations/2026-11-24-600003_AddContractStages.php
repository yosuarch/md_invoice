<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Project contracts paid in stages (termin): down payment, progress payments after a progress handover (BAST),
 * retention after the maintenance period. Percentages per contract (together 100 %). Each stage is invoiced once
 * (invoice.contract_stage_id); the invoice lines are the stage's share of the project proposal's lines.
 */
class AddContractStages extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'contract_id'         => $this->fk(),
            'stage_no'            => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => false],
            'kind'                => ['type' => 'ENUM', 'constraint' => ['DOWN_PAYMENT', 'PROGRESS', 'RETENTION'], 'null' => false, 'default' => 'PROGRESS'],
            'title'               => $this->varchar(128),
            'percent'             => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => false, 'default' => '0'],
            'planned_date'        => ['type' => 'DATE', 'null' => true],
            'guarantee_reference' => $this->varchar(128, true),
            'bast_number'         => $this->varchar(32, true),
            'bast_date'           => ['type' => 'DATE', 'null' => true],
            'bast_received_by'    => $this->varchar(128, true),
            'work_progress'       => ['type' => 'DECIMAL', 'constraint' => '5,2', 'null' => true],
            'bast_note'           => ['type' => 'TEXT', 'null' => true],
        ] + $this->timestamps(false));
        $this->forge->addUniqueKey(['contract_id', 'stage_no']);
        $this->forge->addUniqueKey('bast_number');
        $this->forge->addForeignKey('contract_id', 'contract', 'id', '', 'CASCADE');
        $this->createStandardTable('contract_stage');

        $this->forge->addColumn('invoice', ['contract_stage_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'proposal_id']]);
        $this->db->query('ALTER TABLE `invoice` ADD INDEX `invoice_contract_stage_id` (`contract_stage_id`)');
        $this->db->query('ALTER TABLE `invoice` ADD CONSTRAINT `invoice_contract_stage_id_foreign` FOREIGN KEY (`contract_stage_id`) REFERENCES `contract_stage` (`id`)');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->dropForeignKeyIfExists('invoice', 'invoice_contract_stage_id_foreign');

        if ($this->indexExists('invoice', 'invoice_contract_stage_id')) {
            $this->db->query('ALTER TABLE `invoice` DROP INDEX `invoice_contract_stage_id`');
        }

        if ($this->db->fieldExists('contract_stage_id', 'invoice')) {
            $this->forge->dropColumn('invoice', 'contract_stage_id');
        }

        $this->forge->dropTable('contract_stage', true);
    }
}
