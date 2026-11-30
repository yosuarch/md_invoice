<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * client_proposal_list.reminded_expiry_on: date on which `php spark proposals:check` created the reminder task
 * for a sent proposal close to its "valid until" date (once per validity; cleared when valid_until changes).
 */
class AddProposalExpiryReminder extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addColumn('client_proposal_list', [
            'reminded_expiry_on' => ['type' => 'DATE', 'null' => true, 'after' => 'valid_until'],
        ]);
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropColumn('client_proposal_list', 'reminded_expiry_on');
    }
}
