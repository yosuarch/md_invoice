<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * SPK addendum (price change after the SPK, before invoicing) and the school's own order reference:
 * - agreement.revision_no: proposal revision the SPK was made on (its PDF keeps showing that version);
 *   existing agreements get the proposal's current revision (they were made on the approved version).
 * - agreement.customer_reference / customer_reference_date: the school's order letter, printed on SPK and invoice.
 * - agreement_addendum: append-only; one row per agreed change (old / new revision and totals, reason, signatories).
 */
class AddAgreementAddendum extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addColumn('agreement', [
            'revision_no'             => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true, 'after' => 'proposal_id'],
            'customer_reference'      => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true, 'after' => 'completion_date'],
            'customer_reference_date' => ['type' => 'DATE', 'null' => true, 'after' => 'customer_reference'],
        ]);
        $this->db->query('UPDATE agreement a JOIN client_proposal_list p ON p.id = a.proposal_id SET a.revision_no = NULLIF(p.revision_no, 0)');

        $this->forge->addField($this->idField() + [
            'agreement_id'              => $this->fk(),
            'addendum_no'               => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => false],
            'addendum_number'           => $this->varchar(48),
            'addendum_date'             => ['type' => 'DATE', 'null' => false],
            'reason'                    => ['type' => 'TEXT', 'null' => true],
            'from_revision'             => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true],
            'to_revision'               => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => false],
            'old_grand_total'           => $this->money(),
            'new_grand_total'           => $this->money(),
            'budget_reference'          => $this->varchar(64, true),
            'client_signatory_name'     => $this->varchar(128),
            'client_signatory_position' => $this->varchar(64, true),
            'client_signatory_nip'      => $this->varchar(32, true),
            'store_signatory_name'      => $this->varchar(128),
            'store_signatory_position'  => $this->varchar(64, true),
            'created_by'                => $this->fk(true),
            'created_at'                => ['type' => 'DATETIME', 'null' => false],
        ]);
        $this->forge->addUniqueKey(['agreement_id', 'addendum_no']);
        $this->forge->addUniqueKey('addendum_number');
        $this->forge->addForeignKey('agreement_id', 'agreement', 'id');
        $this->forge->addForeignKey('created_by', 'users', 'id');
        $this->createStandardTable('agreement_addendum');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropTable('agreement_addendum', true);

        foreach (['revision_no', 'customer_reference', 'customer_reference_date'] as $column) {
            if ($this->db->fieldExists($column, 'agreement')) {
                $this->forge->dropColumn('agreement', $column);
            }
        }
    }
}
