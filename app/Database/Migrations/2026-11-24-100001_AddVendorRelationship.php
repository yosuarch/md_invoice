<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Store ↔ vendor relationship around the PO:
 * - product_vendor.quoted_on / valid_until: the vendor's quotation date and how long its price holds;
 * - purchase_order.confirmed_at / confirmed_by_name / confirmed_date: the vendor confirmed the PO (who, and the
 *   delivery date it promised), the basis of the on-time rate;
 * - vendor_list.whatsapp: the phone is reachable on WhatsApp (send the PO with a wa.me link).
 */
class AddVendorRelationship extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addColumn('product_vendor', [
            'quoted_on'   => ['type' => 'DATE', 'null' => true, 'after' => 'lead_time_days'],
            'valid_until' => ['type' => 'DATE', 'null' => true, 'after' => 'quoted_on'],
        ]);
        $this->forge->addColumn('purchase_order', [
            'confirmed_at'      => ['type' => 'DATETIME', 'null' => true, 'after' => 'sent_at'],
            'confirmed_by_name' => ['type' => 'VARCHAR', 'constraint' => 128, 'null' => true, 'after' => 'confirmed_at'],
            'confirmed_date'    => ['type' => 'DATE', 'null' => true, 'after' => 'confirmed_by_name'],
        ]);
        $this->forge->addColumn('vendor_list', [
            'whatsapp' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 1, 'after' => 'phone'],
        ]);
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropColumn('vendor_list', 'whatsapp');
        $this->forge->dropColumn('purchase_order', ['confirmed_at', 'confirmed_by_name', 'confirmed_date']);
        $this->forge->dropColumn('product_vendor', ['quoted_on', 'valid_until']);
    }
}
