<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Database\Support\BaseMigration;

/**
 * export_template: saved data export (dataset, chosen fields in order, filters, format, mode); private to its creator
 * or shared with every user who may export. Audited, soft delete.
 */
class CreateExportTemplate extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->forge->addField($this->idField() + [
            'name'       => $this->varchar(120),
            'dataset'    => $this->varchar(64),
            'fields'     => ['type' => 'TEXT', 'null' => false],
            'filters'    => ['type' => 'TEXT', 'null' => true],
            'format'     => ['type' => 'ENUM', 'constraint' => ['csv', 'xlsx'], 'null' => false, 'default' => 'xlsx'],
            'mode'       => ['type' => 'ENUM', 'constraint' => ['readable', 'raw'], 'null' => false, 'default' => 'readable'],
            'is_shared'  => $this->flag(0),
            'created_by' => $this->fk(true),
        ] + $this->timestamps());
        $this->forge->addKey('dataset');
        $this->forge->addKey('created_by');
        $this->forge->addForeignKey('created_by', 'users', 'id');
        $this->createStandardTable('export_template');
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->forge->dropTable('export_template', true);
    }
}
