<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Contract rate card: agreed unit prices (excl. tax) per product / variant. Call-off lines start with these prices
 * and may not be above them; after activation the prices change only through an addendum
 * (contract_addendum.prices: JSON of the old → new prices).
 */
class AddContractPrices extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'contract_id' => $this->fk(),
            'product_id'  => $this->fk(),
            'variant_id'  => $this->fk(true),
            'variant_key' => ['type' => 'INT', 'unsigned' => true, 'null' => false, 'default' => 0],
            'unit_price'  => ['type' => 'DECIMAL', 'constraint' => '19,6', 'null' => false, 'default' => '0'],
            'note'        => $this->varchar(255, true),
        ] + $this->timestamps(false));
        $this->forge->addUniqueKey(['contract_id', 'product_id', 'variant_key']);
        $this->forge->addForeignKey('contract_id', 'contract', 'id', '', 'CASCADE');
        $this->forge->addForeignKey('product_id', 'product_list', 'id');
        $this->forge->addForeignKey('variant_id', 'product_variant', 'id');
        $this->createStandardTable('contract_price');

        $this->forge->addColumn('contract_addendum', [
            'prices' => ['type' => 'LONGTEXT', 'null' => true, 'after' => 'new_end_date'],
        ]);
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropColumn('contract_addendum', 'prices');
        $this->forge->dropTable('contract_price', true);
    }
}
