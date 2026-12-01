<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Contacts: one row per person × school link (role, job title, primary, left).
 */
class Contacts extends Dataset
{
    public function key(): string
    {
        return 'contacts';
    }

    public function icon(): string
    {
        return 'person-lines-fill';
    }

    public function anyOf(): array
    {
        return ['customers.view'];
    }

    protected function table(): string
    {
        return 'customer_contact_person';
    }

    public function conditions(): array
    {
        return [
            'b.deleted_at IS NULL',
            'EXISTS (SELECT 1 FROM contact_person xp WHERE xp.id = b.contact_id AND xp.deleted_at IS NULL)',
            'EXISTS (SELECT 1 FROM customer_list xc WHERE xc.id = b.customer_id AND xc.deleted_at IS NULL)',
        ];
    }

    public function scopeSql(AccessScope $scope): ?string
    {
        return $scope->seesAll() ? null : $scope->customerSql('b.customer_id');
    }

    protected function define(): void
    {
        $this->rel('person', 'contact_person cp ON cp.id = b.contact_id');
        $this->rel('school', 'customer_list c ON c.id = b.customer_id');
        $this->field('person.first_name', 'cp.cp_first_name', 'name', 'person', ['filter' => true, 'default' => true]);
        $this->field('person.last_name', 'cp.cp_last_name', 'name', 'person', ['default' => true]);
        $this->field('person.phone', 'cp.cp_phone', 'text', 'person', ['filter' => true, 'default' => true]);
        $this->field('person.whatsapp', 'cp.cp_whatsapp', 'bool', 'person');
        $this->field('person.email', 'cp.cp_email', 'text', 'person', ['default' => true]);
        $this->field('person.nip', 'cp.cp_nip', 'text', 'person');
        $this->field('person.note', 'cp.cp_note', 'text', 'person');
        $this->field('person.is_active', 'cp.is_active', 'bool', 'person', ['filter' => true]);
        $this->field('role', self::lookup('contact_role', 'b.role_id', 'code'), 'code:contactRole', null,
            ['filter' => true, 'default' => true, 'options' => ['HEADMASTER', 'TREASURER', 'OPERATOR', 'COMMITTEE', 'FOUNDATION', 'OTHER']]);
        $this->field('position', 'b.ccp_position', 'name', null, ['default' => true]);
        $this->field('is_primary', 'b.is_primary', 'bool', null, ['filter' => true, 'default' => true]);
        $this->field('ended_on', 'b.ended_on', 'date', null, ['filter' => true]);
        $this->field('current', '(b.ended_on IS NULL)', 'bool', null, ['filter' => true]);
        $this->schoolFields('school', 'c', true);
    }
}
