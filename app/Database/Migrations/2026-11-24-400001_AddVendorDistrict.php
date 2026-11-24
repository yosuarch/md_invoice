<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * vendor_list.district: kecamatan, so the vendor address uses the same province → regency/city → district dropdowns
 * as school addresses (names stored lower case, validated as one chain by RegionModel::chainError()).
 */
class AddVendorDistrict extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addColumn('vendor_list', [
            'district' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'address'],
        ]);
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropColumn('vendor_list', 'district');
    }
}
