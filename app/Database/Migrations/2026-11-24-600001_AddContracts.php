<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Contracts (Kontrak): a framework agreement or project with a budget ceiling above the proposals (call-off orders).
 * - contract_scope: lookup (construction, electrical, mechanical, furniture, other);
 * - contract: header, ceiling, funding / budget / procurement references, validity, status, signatories, clauses;
 *   drafts hold a DRAFT-<random> placeholder number, the KTR number is assigned when activated;
 * - contract_addendum: append-only record of agreed changes (ceiling, end date) with old → new values;
 * - client_proposal_list.contract_id (call-off orders), crm_activity.contract_id (activities & tasks).
 */
class AddContracts extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'code'       => $this->varchar(32),
            'name'       => $this->varchar(64),
            'sort_order' => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => false, 'default' => 0],
        ] + $this->timestamps());
        $this->forge->addUniqueKey('code');
        $this->createStandardTable('contract_scope');

        $this->forge->addField($this->idField() + [
            'contract_number'           => $this->varchar(32),
            'customer_id'               => $this->fk(),
            'title'                     => $this->varchar(200),
            'scope_id'                  => $this->fk(true),
            'contract_type'             => ['type' => 'ENUM', 'constraint' => ['FRAMEWORK', 'PROJECT'], 'null' => false, 'default' => 'FRAMEWORK'],
            'budget_ceiling'            => $this->money(),
            'funding_source_id'         => $this->fk(true),
            'budget_reference'          => $this->varchar(64, true),
            'procurement_reference'     => $this->varchar(128, true),
            'procurement_date'          => ['type' => 'DATE', 'null' => true],
            'start_date'                => ['type' => 'DATE', 'null' => false],
            'end_date'                  => ['type' => 'DATE', 'null' => false],
            'exclusive'                 => $this->flag(0),
            'status'                    => ['type' => 'ENUM', 'constraint' => ['DRAFT', 'ACTIVE', 'COMPLETED', 'TERMINATED'], 'null' => false, 'default' => 'DRAFT'],
            'sales_rep_id'              => $this->fk(true),
            'client_signatory_name'     => $this->varchar(128, true),
            'client_signatory_position' => $this->varchar(64, true),
            'client_signatory_nip'      => $this->varchar(32, true),
            'store_signatory_name'      => $this->varchar(128, true),
            'store_signatory_position'  => $this->varchar(64, true),
            'contract_date'             => ['type' => 'DATE', 'null' => true],
            'terms'                     => ['type' => 'TEXT', 'null' => true],
            'notes'                     => ['type' => 'TEXT', 'null' => true],
            'activated_at'              => ['type' => 'DATETIME', 'null' => true],
            'activated_by'              => $this->fk(true),
            'closed_at'                 => ['type' => 'DATETIME', 'null' => true],
            'closed_by'                 => $this->fk(true),
            'close_reason'              => ['type' => 'TEXT', 'null' => true],
            'created_by'                => $this->fk(true),
        ] + $this->timestamps());
        $this->forge->addUniqueKey('contract_number');
        $this->forge->addKey(['customer_id', 'status']);
        $this->forge->addKey(['status', 'end_date']);
        $this->forge->addForeignKey('customer_id', 'customer_list', 'id');
        $this->forge->addForeignKey('scope_id', 'contract_scope', 'id');
        $this->forge->addForeignKey('funding_source_id', 'funding_source', 'id');
        $this->forge->addForeignKey('sales_rep_id', 'sales_representative', 'id');
        $this->forge->addForeignKey('activated_by', 'users', 'id');
        $this->forge->addForeignKey('closed_by', 'users', 'id');
        $this->forge->addForeignKey('created_by', 'users', 'id');
        $this->createStandardTable('contract');

        $this->forge->addField($this->idField() + [
            'contract_id'      => $this->fk(),
            'addendum_no'      => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => false],
            'addendum_number'  => $this->varchar(48),
            'addendum_date'    => ['type' => 'DATE', 'null' => false],
            'reason'           => ['type' => 'TEXT', 'null' => false],
            'old_ceiling'      => $this->money(),
            'new_ceiling'      => $this->money(),
            'old_end_date'     => ['type' => 'DATE', 'null' => false],
            'new_end_date'     => ['type' => 'DATE', 'null' => false],
            'budget_reference' => $this->varchar(64, true),
            'created_by'       => $this->fk(true),
            'created_at'       => ['type' => 'DATETIME', 'null' => false],
        ]);
        $this->forge->addUniqueKey(['contract_id', 'addendum_no']);
        $this->forge->addUniqueKey('addendum_number');
        $this->forge->addForeignKey('contract_id', 'contract', 'id');
        $this->forge->addForeignKey('created_by', 'users', 'id');
        $this->createStandardTable('contract_addendum');

        foreach (['client_proposal_list' => 'customer_id', 'crm_activity' => 'invoice_id'] as $table => $after) {
            $this->forge->addColumn($table, ['contract_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => $after]]);
            $this->db->query("ALTER TABLE `{$table}` ADD INDEX `{$table}_contract_id` (`contract_id`)");
            $this->db->query("ALTER TABLE `{$table}` ADD CONSTRAINT `{$table}_contract_id_foreign` FOREIGN KEY (`contract_id`) REFERENCES `contract` (`id`)");
        }
    }

    /**
     * @return void
     */
    public function down(): void
    {
        foreach (['client_proposal_list', 'crm_activity'] as $table) {
            $this->dropForeignKeyIfExists($table, "{$table}_contract_id_foreign");

            if ($this->indexExists($table, "{$table}_contract_id")) {
                $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$table}_contract_id`");
            }

            if ($this->db->fieldExists('contract_id', $table)) {
                $this->forge->dropColumn($table, 'contract_id');
            }
        }

        $this->forge->dropTable('contract_addendum', true);
        $this->forge->dropTable('contract', true);
        $this->forge->dropTable('contract_scope', true);
    }
}
