<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Custom tax formula per tax code (2026-11-29, Settings → Lookups → Tax rates, Dolibarr-like): tax_rate.formula
 * (NULL = the default rule dpp × rate / 100), copied to the item lines as tax_formula like the DPP factor, so a
 * document keeps the formula it was made with (database.md §11.3). Evaluated by App\Libraries\TaxFormula.
 * Issued invoice / credit note lines stay protected by the existing triggers (no trigger change).
 */
class AddTaxFormula extends BaseMigration
{
    private const LINE_TABLES = ['client_proposal_item', 'invoice_item', 'credit_note_item', 'purchase_order_item'];

    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addColumn('tax_rate', [
            'formula' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'dpp_denominator'],
        ]);

        foreach (self::LINE_TABLES as $table) {
            $this->forge->addColumn($table, [
                'tax_formula' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true, 'after' => 'dpp_den'],
            ]);
        }
    }

    /**
     * @return void
     */
    public function down(): void
    {
        foreach (self::LINE_TABLES as $table) {
            $this->forge->dropColumn($table, 'tax_formula');
        }

        $this->forge->dropColumn('tax_rate', 'formula');
    }
}
