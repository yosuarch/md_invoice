<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * product_category lookup (flat list, sort_order) and product_list.category_id (optional).
 * Used by the product list / picker filters and the catalogue seeders (construction materials, stationery).
 */
class AddProductCategories extends BaseMigration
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
        $this->createStandardTable('product_category');

        $this->forge->addColumn('product_list', [
            'category_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'pl_type'],
        ]);
        $this->db->query('ALTER TABLE `product_list` ADD CONSTRAINT `product_list_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `product_category` (`id`)');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->dropForeignKeyIfExists('product_list', 'product_list_category_id_foreign');

        if ($this->db->fieldExists('category_id', 'product_list')) {
            $this->forge->dropColumn('product_list', 'category_id');
        }

        $this->forge->dropTable('product_category', true);
    }
}
