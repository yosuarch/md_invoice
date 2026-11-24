<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Below-minimum price approval, in-app notifications and the school's budget (ARKAS / RAB) ceiling:
 * - client_proposal_list.price_approval (NONE / PENDING / APPROVED / REJECTED) + price_approved_by / _at;
 *   client_proposal_item.min_price_at_entry: the minimum price a line was below when it was entered (NULL = OK).
 * - proposal_price_approval: append-only log of requests and decisions.
 * - notification: in-app notifications per user.
 * - client_proposal_list.budget_reference; client_proposal_item / invoice_item.budget_unit_price: the ARKAS / RAB
 *   unit price incl. tax (a ceiling: a line may not be priced above it).
 */
class AddPriceApprovalAndBudget extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addColumn('client_proposal_list', [
            'price_approval'    => ['type' => 'ENUM', 'constraint' => ['NONE', 'PENDING', 'APPROVED', 'REJECTED'], 'null' => false, 'default' => 'NONE', 'after' => 'status_updated_at'],
            'price_approved_by' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'price_approval'],
            'price_approved_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'price_approved_by'],
            'budget_reference'  => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true, 'after' => 'funding_source_id'],
        ]);
        $this->db->query('ALTER TABLE `client_proposal_list` ADD CONSTRAINT `client_proposal_list_price_approved_by_foreign` FOREIGN KEY (`price_approved_by`) REFERENCES `users` (`id`)');

        $this->forge->addColumn('client_proposal_item', [
            'min_price_at_entry' => ['null' => true, 'after' => 'unit_price_incl'] + $this->money(false),
            'budget_unit_price'  => ['null' => true, 'after' => 'min_price_at_entry'] + $this->money(false),
        ]);
        $this->forge->addColumn('invoice_item', [
            'budget_unit_price' => ['null' => true, 'after' => 'unit_price_incl'] + $this->money(false),
        ]);

        $this->forge->addField($this->idField() + [
            'proposal_id' => $this->fk(),
            'action'      => ['type' => 'ENUM', 'constraint' => ['REQUESTED', 'APPROVED', 'REJECTED'], 'null' => false],
            'lines'       => ['type' => 'LONGTEXT', 'null' => true],
            'note'        => ['type' => 'TEXT', 'null' => true],
            'created_by'  => $this->fk(true),
            'created_at'  => ['type' => 'DATETIME', 'null' => false],
        ]);
        $this->forge->addKey('proposal_id');
        $this->forge->addForeignKey('proposal_id', 'client_proposal_list', 'id', '', 'RESTRICT');
        $this->forge->addForeignKey('created_by', 'users', 'id', '', 'RESTRICT');
        $this->createStandardTable('proposal_price_approval');

        $this->forge->addField($this->idField() + [
            'user_id'    => $this->fk(),
            'type'       => $this->varchar(32),
            'params'     => ['type' => 'TEXT', 'null' => true],
            'url'        => $this->varchar(255, true),
            'read_at'    => ['type' => 'DATETIME', 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => false],
        ]);
        $this->forge->addKey(['user_id', 'read_at']);
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->createStandardTable('notification');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropTable('notification', true);
        $this->forge->dropTable('proposal_price_approval', true);

        if ($this->db->fieldExists('budget_unit_price', 'invoice_item')) {
            $this->forge->dropColumn('invoice_item', 'budget_unit_price');
        }

        foreach (['min_price_at_entry', 'budget_unit_price'] as $column) {
            if ($this->db->fieldExists($column, 'client_proposal_item')) {
                $this->forge->dropColumn('client_proposal_item', $column);
            }
        }

        $this->dropForeignKeyIfExists('client_proposal_list', 'client_proposal_list_price_approved_by_foreign');

        foreach (['price_approval', 'price_approved_by', 'price_approved_at', 'budget_reference'] as $column) {
            if ($this->db->fieldExists($column, 'client_proposal_list')) {
                $this->forge->dropColumn('client_proposal_list', $column);
            }
        }
    }
}
