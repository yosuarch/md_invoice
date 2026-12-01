<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;
use App\Services\AccessScope;

/**
 * Schools (customers): one row per school, with the default addresses, primary contact and order figures.
 */
class Schools extends Dataset
{
    public function key(): string
    {
        return 'schools';
    }

    public function icon(): string
    {
        return 'building';
    }

    public function anyOf(): array
    {
        return ['customers.view'];
    }

    protected function table(): string
    {
        return 'customer_list';
    }

    public function scopeSql(AccessScope $scope): ?string
    {
        return $scope->seesAll() ? null : $scope->customerSql('b.id');
    }

    protected function define(): void
    {
        $address = static fn (string $type, string $col): string => "(SELECT ca.{$col} FROM customer_address ca WHERE ca.customer_id = b.id AND ca.address_type = '{$type}' AND ca.deleted_at IS NULL ORDER BY ca.is_default DESC, ca.id LIMIT 1)";
        $primary = static fn (string $expr): string => "(SELECT {$expr} FROM customer_contact_person l JOIN contact_person cp ON cp.id = l.contact_id WHERE l.customer_id = b.id AND l.is_primary = 1 AND l.ended_on IS NULL AND l.deleted_at IS NULL AND cp.deleted_at IS NULL ORDER BY l.id LIMIT 1)";
        $billed  = "FROM invoice x JOIN invoice_status xs ON xs.id = x.status_id WHERE x.customer_id = b.id AND x.deleted_at IS NULL AND xs.code NOT IN ('DRAFT', 'VOID')";

        $this->schoolFields(null, 'b', true);
        $this->markDefault('school_level', 'school_status', 'city', 'phone');
        $this->field('billing_address', $address('BILLING', 'address_line'), 'name');
        $this->field('postal_code', $address('BILLING', 'postal_code'), 'text');
        $this->field('shipping_address', $address('SHIPPING', 'address_line'), 'name');
        $this->field('shipping_city', $address('SHIPPING', 'city'), 'name');
        $this->field('primary_contact', $primary("TRIM(CONCAT(cp.cp_first_name, ' ', COALESCE(cp.cp_last_name, '')))"), 'name', null, ['default' => true]);
        $this->field('primary_contact_role', $primary('(SELECT cr.code FROM contact_role cr WHERE cr.id = l.role_id)'), 'code:contactRole');
        $this->field('primary_contact_phone', $primary('cp.cp_phone'), 'text', null, ['default' => true]);
        $this->field('payment_terms', self::lookup('payment_terms', 'b.default_payment_term_id', 'code'), 'text');
        $this->field('credit_limit', 'b.credit_limit', 'money');
        $this->field('is_active', 'b.is_active', 'bool', null, ['filter' => true]);
        $this->field('proposal_count', '(SELECT COUNT(*) FROM client_proposal_list x WHERE x.customer_id = b.id AND x.deleted_at IS NULL)', 'int');
        $this->field('invoice_count', "(SELECT COUNT(*) {$billed})", 'int');
        $this->field('invoiced_total', "(SELECT COALESCE(SUM(x.grand_total - x.credit_total), 0) {$billed})", 'money', null, ['filter' => true]);
        $this->field('open_balance', "(SELECT COALESCE(SUM(x.grand_total - x.credit_total - x.amount_paid - x.withheld_total + x.refunded_total), 0) {$billed} AND xs.code NOT IN ('CANCELLED'))", 'money', null, ['filter' => true]);
        $this->field('last_invoice_date', "(SELECT MAX(x.issue_date) {$billed})", 'date', null, ['filter' => true]);
        $this->field('created_at', 'b.created_at', 'datetime', null, ['filter' => true]);
    }
}
