<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * Deletion with approval (four-eyes): an app administrator asks to soft-delete a record (master data not in use or a
 * draft without a number), a different user with records.delete_approve decides. Approved = soft delete of the record
 * and its child rows (ids kept in deleted_children for an exact restore). Audited, no soft delete of its own.
 */
class AddDeletionRequests extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'entity_type'      => $this->varchar(32),
            'entity_id'        => ['type' => 'INT', 'unsigned' => true, 'null' => false],
            'label'            => $this->varchar(200),
            'reason'           => ['type' => 'TEXT', 'null' => false],
            'status'           => ['type' => 'ENUM', 'constraint' => ['PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'], 'null' => false, 'default' => 'PENDING'],
            'requested_by'     => $this->fk(),
            'decided_by'       => $this->fk(true),
            'decided_at'       => ['type' => 'DATETIME', 'null' => true],
            'decision_note'    => ['type' => 'TEXT', 'null' => true],
            'deleted_children' => ['type' => 'TEXT', 'null' => true],
            'restored_at'      => ['type' => 'DATETIME', 'null' => true],
            'restored_by'      => $this->fk(true),
        ] + $this->timestamps(false));
        $this->forge->addKey(['entity_type', 'entity_id']);
        $this->forge->addKey('status');
        $this->forge->addForeignKey('requested_by', 'users', 'id');
        $this->forge->addForeignKey('decided_by', 'users', 'id');
        $this->forge->addForeignKey('restored_by', 'users', 'id');
        $this->createStandardTable('deletion_request');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropTable('deletion_request', true);
    }
}
