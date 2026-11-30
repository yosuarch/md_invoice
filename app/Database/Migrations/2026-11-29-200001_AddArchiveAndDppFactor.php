<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Two independent additions (2026-11-29):
 *  - Archive: client_proposal_list / contract archived_at + archived_by (finished orders and closed contracts are
 *    hidden from the working lists; nothing is deleted).
 *  - DPP factor per tax rate (PPN 12% on a DPP "nilai lain" of 11/12, PMK 131/2024): tax_rate.dpp_numerator /
 *    dpp_denominator, copied to the lines (dpp_num / dpp_den) with the line's DPP (dpp_amount) and the document's
 *    DPP total (dpp_total). NULL everywhere = DPP is the full price (all existing rows).
 */
class AddArchiveAndDppFactor extends BaseMigration
{
    private const LINE_TABLES   = ['client_proposal_item', 'invoice_item', 'credit_note_item', 'purchase_order_item'];
    private const HEADER_TABLES = ['client_proposal_list', 'invoice', 'credit_note', 'purchase_order'];
    private const ARCHIVE       = ['client_proposal_list', 'contract'];

    /**
     * @return void
     */
    public function up(): void
    {
        foreach (self::ARCHIVE as $table) {
            $this->forge->addColumn($table, [
                'archived_at' => ['type' => 'DATETIME', 'null' => true],
                'archived_by' => $this->fk(true),
            ]);
            $this->db->query("ALTER TABLE `{$table}` ADD CONSTRAINT `{$table}_archived_by_foreign` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`)");
        }

        $this->forge->addColumn('tax_rate', [
            'dpp_numerator'   => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true, 'after' => 'rate'],
            'dpp_denominator' => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true, 'after' => 'dpp_numerator'],
        ]);

        foreach (self::LINE_TABLES as $table) {
            $this->forge->addColumn($table, [
                'dpp_num'    => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true, 'after' => 'tax_code'],
                'dpp_den'    => ['type' => 'SMALLINT', 'unsigned' => true, 'null' => true, 'after' => 'dpp_num'],
                'dpp_amount' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'null' => true, 'after' => 'dpp_den'],
            ]);
        }

        foreach (self::HEADER_TABLES as $table) {
            $this->forge->addColumn($table, [
                'dpp_total' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'null' => true, 'after' => 'subtotal'],
            ]);
        }
    }

    /**
     * @return void
     */
    public function down(): void
    {
        foreach (self::HEADER_TABLES as $table) {
            $this->forge->dropColumn($table, 'dpp_total');
        }

        foreach (self::LINE_TABLES as $table) {
            $this->forge->dropColumn($table, ['dpp_num', 'dpp_den', 'dpp_amount']);
        }

        $this->forge->dropColumn('tax_rate', ['dpp_numerator', 'dpp_denominator']);

        foreach (self::ARCHIVE as $table) {
            $this->dropForeignKeyIfExists($table, "{$table}_archived_by_foreign");
            $this->forge->dropColumn($table, ['archived_at', 'archived_by']);
        }
    }
}
