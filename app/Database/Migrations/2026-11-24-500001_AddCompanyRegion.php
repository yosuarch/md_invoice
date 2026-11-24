<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Company address with the same region dropdowns as schools and vendors: company_profile.address stays the street
 * line; district / city / province (names, lower case) and postal_code are printed after it on documents.
 */
class AddCompanyRegion extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addColumn('company_profile', [
            'district'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'address'],
            'city'        => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'district'],
            'province'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'city'],
            'postal_code' => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true, 'after' => 'province'],
        ]);
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropColumn('company_profile', ['district', 'city', 'province', 'postal_code']);
    }
}
