<?php

declare(strict_types=1);

namespace App\Exports;

use App\Services\AccessScope;

/**
 * One exportable dataset: a base table (alias `b`, one row per base record), the to-one relations it may join
 * and the fields the user can pick. SQL expressions are code constants; user input only chooses field keys and
 * filter values (bound parameters), see ExportService.
 *
 * Field keys: base fields are plain (`number`), related fields carry the relation key (`school.npsn`).
 * Field types (ValueFormatter): text, name (stored lower case), code:<Labels group>, itemType, money, qty, price,
 * rate, int, date, datetime, bool.
 */
abstract class Dataset
{
    /**
     * @var array<string, array{join: string, parent: string|null, perm: string|null}>|null
     */
    private ?array $relations = null;

    /**
     * @var array<string, array{key: string, expr: string, type: string, rel: string|null, label: string, perm: string|null, filter: bool, default: bool, options: list<string>}>
     */
    private array $fields = [];

    /**
     * Dataset key (URL, templates, audit, language keys ds_<key>).
     *
     * @return string
     */
    abstract public function key(): string;

    /**
     * Bootstrap icon name.
     *
     * @return string
     */
    abstract public function icon(): string;

    /**
     * Base table (aliased `b`).
     *
     * @return string
     */
    abstract protected function table(): string;

    /**
     * Declare relations and fields with rel() / field() and the block helpers.
     *
     * @return void
     */
    abstract protected function define(): void;

    /**
     * The user needs at least one of these permissions.
     *
     * @return list<string>
     */
    abstract public function anyOf(): array;

    /**
     * The user also needs all of these permissions.
     *
     * @return list<string>
     */
    public function allOf(): array
    {
        return [];
    }

    /**
     * Dataset without record-level scope: only for users who see all records.
     *
     * @return bool
     */
    public function needsViewAll(): bool
    {
        return false;
    }

    /**
     * Record-level scope of the base table (AccessScope), or null when the dataset has no sales scope.
     *
     * @param AccessScope $scope Scope of the exporting user.
     *
     * @return string|null SQL condition on alias `b`.
     */
    public function scopeSql(AccessScope $scope): ?string
    {
        return null;
    }

    /**
     * Fixed conditions on alias `b` (soft deletes of the base and of its parent document).
     *
     * @return list<string>
     */
    public function conditions(): array
    {
        return ['b.deleted_at IS NULL'];
    }

    /**
     * Field key used for the default date range filter, or null.
     *
     * @return string|null
     */
    public function dateField(): ?string
    {
        return null;
    }

    /**
     * Fields selected when a new export of this dataset starts.
     *
     * @return list<string>
     */
    public function defaultFields(): array
    {
        return array_keys(array_filter($this->fields(), static fn (array $f): bool => $f['default']));
    }

    /**
     * FROM clause.
     *
     * @return string
     */
    public function from(): string
    {
        return $this->table() . ' b';
    }

    /**
     * @return array<string, array{join: string, parent: string|null, perm: string|null}>
     */
    public function relations(): array
    {
        $this->load();

        return $this->relations;
    }

    /**
     * @return array<string, array{key: string, expr: string, type: string, rel: string|null, label: string, perm: string|null, filter: bool, default: bool, options: list<string>}>
     */
    public function fields(): array
    {
        $this->load();

        return $this->fields;
    }

    /**
     * Dataset title in the screen language.
     *
     * @return string
     */
    public function title(): string
    {
        return lang('Exports.ds_' . $this->key());
    }

    /**
     * Dataset description in the screen language.
     *
     * @return string
     */
    public function description(): string
    {
        return lang('Exports.dsText_' . $this->key());
    }

    /**
     * Column header of a field in the screen language ("School: NPSN").
     *
     * @param string $key Field key.
     *
     * @return string
     */
    public function header(string $key): string
    {
        $field = $this->fields()[$key];
        $label = lang($field['label']);

        return $field['rel'] === null ? $label : self::relationTitle($field['rel']) . ': ' . $label;
    }

    /**
     * Title of a relation group in the screen language.
     *
     * @param string|null $rel Relation key (null = the dataset's own fields).
     *
     * @return string
     */
    public static function relationTitle(?string $rel): string
    {
        return lang('Exports.rel_' . ($rel ?? 'base'));
    }

    /**
     * Run define() once.
     *
     * @return void
     */
    private function load(): void
    {
        if ($this->relations === null) {
            $this->relations = [];
            $this->define();
        }
    }

    /**
     * Declare a to-one relation (LEFT JOIN). Declare parents before children.
     *
     * @param string      $key    Relation key (also the alias prefix of its fields).
     * @param string      $join   "table alias ON condition" (include `alias.deleted_at IS NULL` for soft-deleted tables).
     * @param string|null $parent Relation this join depends on.
     * @param string|null $perm   Extra permission for every field of the relation.
     *
     * @return void
     */
    protected function rel(string $key, string $join, ?string $parent = null, ?string $perm = null): void
    {
        $this->relations[$key] = ['join' => $join, 'parent' => $parent, 'perm' => $perm];
    }

    /**
     * Declare a field.
     *
     * @param string               $key  Field key (`col` or `rel.col`).
     * @param string               $expr SQL expression.
     * @param string               $type Field type (see class doc).
     * @param string|null          $rel  Relation the expression needs (null = base table).
     * @param array<string, mixed> $opts label (language key, default Exports.col_<last key part>), perm, filter (bool),
     *                                   default (bool), options (codes for a code filter).
     *
     * @return void
     */
    protected function field(string $key, string $expr, string $type, ?string $rel = null, array $opts = []): void
    {
        $short = str_contains($key, '.') ? substr($key, strrpos($key, '.') + 1) : $key;

        $this->fields[$key] = [
            'key'     => $key,
            'expr'    => $expr,
            'type'    => $type,
            'rel'     => $rel,
            'label'   => (string) ($opts['label'] ?? 'Exports.col_' . $short),
            'perm'    => $opts['perm'] ?? null,
            'filter'  => (bool) ($opts['filter'] ?? false),
            'default' => (bool) ($opts['default'] ?? false),
            'options' => $opts['options'] ?? [],
        ];
    }

    /**
     * Mark declared fields as selected by default.
     *
     * @param string ...$keys Field keys.
     *
     * @return void
     */
    protected function markDefault(string ...$keys): void
    {
        foreach ($keys as $key) {
            $this->fields[$key]['default'] = true;
        }
    }

    /**
     * Key of a field: plain for the base table, `rel.col` for a relation.
     *
     * @param string|null $rel Relation key.
     * @param string      $col Column key.
     *
     * @return string
     */
    private static function k(?string $rel, string $col): string
    {
        return $rel === null ? $col : $rel . '.' . $col;
    }

    // ------------------------------------------------------------------
    // Shared field blocks
    // ------------------------------------------------------------------

    /**
     * Name of a user (full name, else username).
     *
     * @param string $column Users id column.
     *
     * @return string
     */
    protected static function userName(string $column): string
    {
        return "(SELECT COALESCE(NULLIF(u.full_name, ''), u.username) FROM users u WHERE u.id = {$column})";
    }

    /**
     * Name of a row of a lookup table.
     *
     * @param string $table  Lookup table.
     * @param string $column Id column.
     * @param string $name   Name column.
     *
     * @return string
     */
    protected static function lookup(string $table, string $column, string $name = 'name'): string
    {
        return "(SELECT lk.{$name} FROM {$table} lk WHERE lk.id = {$column})";
    }

    /**
     * School (customer_list) fields.
     *
     * @param string|null $rel      Relation key (null = base table).
     * @param string      $a        Table alias.
     * @param bool        $defaults Mark name and NPSN as default fields.
     *
     * @return void
     */
    protected function schoolFields(?string $rel, string $a, bool $defaults = false): void
    {
        $billing = static fn (string $col): string => "(SELECT ca.{$col} FROM customer_address ca WHERE ca.customer_id = {$a}.id AND ca.address_type = 'BILLING' AND ca.deleted_at IS NULL ORDER BY ca.is_default DESC, ca.id LIMIT 1)";

        $this->field(self::k($rel, 'school_name'), "{$a}.cl_organization_name", 'name', $rel, ['filter' => true, 'default' => $defaults]);
        $this->field(self::k($rel, 'npsn'), "{$a}.npsn", 'text', $rel, ['filter' => true, 'default' => $defaults]);
        $this->field(self::k($rel, 'school_level'), self::lookup('school_level', "{$a}.school_level_id", 'code'), 'text', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'school_status'), "{$a}.school_status", 'code:schoolStatus', $rel, ['filter' => true, 'options' => ['PUBLIC', 'PRIVATE']]);
        $this->field(self::k($rel, 'npwp'), "{$a}.cl_tax_id", 'text', $rel);
        $this->field(self::k($rel, 'email'), "{$a}.cl_email", 'text', $rel);
        $this->field(self::k($rel, 'phone'), "{$a}.cl_phone", 'text', $rel);
        $this->field(self::k($rel, 'district'), $billing('district'), 'name', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'city'), $billing('city'), 'name', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'province'), $billing('province'), 'name', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'school_reps'), "(SELECT GROUP_CONCAT(sr.rep_name ORDER BY sr.rep_name SEPARATOR ', ') FROM customer_sales_rep csr JOIN sales_representative sr ON sr.id = csr.sales_rep_id WHERE csr.customer_id = {$a}.id)", 'name', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'school_uuid'), "{$a}.cl_id", 'text', $rel);
    }

    /**
     * Proposal (client_proposal_list) header fields.
     *
     * @param string|null $rel      Relation key.
     * @param string      $a        Alias.
     * @param bool        $defaults Mark number, date, status and total as defaults.
     *
     * @return void
     */
    protected function proposalFields(?string $rel, string $a, bool $defaults = false): void
    {
        $d = ['default' => $defaults];
        $this->field(self::k($rel, 'proposal_number'), "{$a}.cpl_id", 'text', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'proposal_title'), "{$a}.cpl_proposal_title", 'name', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'proposal_status'), self::lookup('client_proposal_status', "{$a}.status_id", 'code'), 'code:proposalStatus', $rel,
            ['filter' => true, 'options' => ['DRAFT', 'PROPOSE', 'UNDER_REVIEW', 'STORE_APPROVE', 'CANCEL_BY_CLIENT', 'CANCEL_BY_STORE']] + $d);
        $this->field(self::k($rel, 'created_at'), "{$a}.created_at", 'datetime', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'status_updated_at'), "{$a}.status_updated_at", 'datetime', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'revision_no'), "{$a}.revision_no", 'int', $rel);
        $this->field(self::k($rel, 'valid_until'), "{$a}.valid_until", 'date', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'delivery_date'), "{$a}.delivery_date", 'date', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'funding_source'), self::lookup('funding_source', "{$a}.funding_source_id"), 'text', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'sales_rep'), self::lookup('sales_representative', "{$a}.sales_rep_id", 'rep_name'), 'name', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'payment_terms'), self::lookup('payment_terms', "{$a}.payment_term_id", 'code'), 'text', $rel);
        $this->field(self::k($rel, 'shipment'), self::lookup('shipment', "{$a}.shipment_id"), 'text', $rel);
        $this->field(self::k($rel, 'budget_reference'), "{$a}.budget_reference", 'text', $rel);
        $this->field(self::k($rel, 'price_approval'), "{$a}.price_approval", 'text', $rel, ['filter' => true, 'options' => ['NONE', 'PENDING', 'APPROVED', 'REJECTED']]);
        $this->field(self::k($rel, 'subtotal'), "{$a}.subtotal", 'money', $rel);
        $this->field(self::k($rel, 'discount_total'), "{$a}.discount_total", 'money', $rel);
        $this->field(self::k($rel, 'tax_total'), "{$a}.tax_total", 'money', $rel);
        $this->field(self::k($rel, 'grand_total'), "{$a}.grand_total", 'money', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'note'), "{$a}.cpl_note", 'text', $rel);
        $this->field(self::k($rel, 'created_by'), self::userName("{$a}.created_by"), 'name', $rel);
    }

    /**
     * Invoice header fields.
     *
     * @param string|null $rel      Relation key.
     * @param string      $a        Alias.
     * @param bool        $defaults Mark number, dates, status and totals as defaults.
     *
     * @return void
     */
    protected function invoiceFields(?string $rel, string $a, bool $defaults = false): void
    {
        $d       = ['default' => $defaults];
        $status  = self::lookup('invoice_status', "{$a}.status_id", 'code');
        $balance = "({$a}.grand_total - {$a}.credit_total - {$a}.amount_paid - {$a}.withheld_total + {$a}.refunded_total)";

        $this->field(self::k($rel, 'invoice_number'), "{$a}.invoice_number", 'text', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'invoice_status'), $status, 'code:invoiceStatus', $rel,
            ['filter' => true, 'options' => ['DRAFT', 'ISSUED', 'PARTIALLY_PAID', 'PAID', 'OVERDUE', 'VOID', 'CANCELLED']] + $d);
        $this->field(self::k($rel, 'issue_date'), "{$a}.issue_date", 'date', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'due_date'), "{$a}.due_date", 'date', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'days_past_due'),
            "(CASE WHEN {$status} IN ('ISSUED', 'PARTIALLY_PAID', 'OVERDUE') AND {$a}.due_date < CURDATE() AND {$balance} > 0 THEN DATEDIFF(CURDATE(), {$a}.due_date) ELSE 0 END)",
            'int', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'funding_source'), self::lookup('funding_source', "{$a}.funding_source_id"), 'text', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'funding_bos'), "(SELECT fs.is_bos FROM funding_source fs WHERE fs.id = {$a}.funding_source_id)", 'bool', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'sales_rep'), self::lookup('sales_representative', "{$a}.sales_rep_id", 'rep_name'), 'name', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'payment_terms'), self::lookup('payment_terms', "{$a}.payment_term_id", 'code'), 'text', $rel);
        $this->field(self::k($rel, 'payment_method'), self::lookup('payment_method', "{$a}.payment_method_id"), 'text', $rel);
        $this->field(self::k($rel, 'billing_address'), "{$a}.billing_address", 'name', $rel);
        $this->field(self::k($rel, 'customer_npwp'), "{$a}.customer_tax_id", 'text', $rel);
        $this->field(self::k($rel, 'subtotal'), "{$a}.subtotal", 'money', $rel);
        $this->field(self::k($rel, 'discount_total'), "{$a}.discount_total", 'money', $rel);
        $this->field(self::k($rel, 'dpp_total'), "{$a}.dpp_total", 'money', $rel);
        $this->field(self::k($rel, 'tax_total'), "{$a}.tax_total", 'money', $rel, $d);
        $this->field(self::k($rel, 'shipping_cost'), "{$a}.shipping_cost", 'money', $rel);
        $this->field(self::k($rel, 'grand_total'), "{$a}.grand_total", 'money', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'withholding_total'), "{$a}.withholding_total", 'money', $rel);
        $this->field(self::k($rel, 'net_expected'), "({$a}.grand_total - {$a}.withholding_total)", 'money', $rel);
        $this->field(self::k($rel, 'amount_paid'), "{$a}.amount_paid", 'money', $rel, $d);
        $this->field(self::k($rel, 'withheld_total'), "{$a}.withheld_total", 'money', $rel);
        $this->field(self::k($rel, 'credit_total'), "{$a}.credit_total", 'money', $rel);
        $this->field(self::k($rel, 'refunded_total'), "{$a}.refunded_total", 'money', $rel);
        $this->field(self::k($rel, 'balance'), $balance, 'money', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'issued_at'), "{$a}.issued_at", 'datetime', $rel);
        $this->field(self::k($rel, 'void_reason'), "{$a}.void_reason", 'text', $rel);
        $this->field(self::k($rel, 'notes'), "{$a}.notes", 'text', $rel);
        $this->field(self::k($rel, 'created_by'), self::userName("{$a}.created_by"), 'name', $rel);
    }

    /**
     * Credit note header fields.
     *
     * @param string|null $rel      Relation key.
     * @param string      $a        Alias.
     * @param bool        $defaults Mark number, date, reason and total as defaults.
     *
     * @return void
     */
    protected function creditNoteFields(?string $rel, string $a, bool $defaults = false): void
    {
        $d = ['default' => $defaults];
        $this->field(self::k($rel, 'credit_note_number'), "{$a}.credit_note_number", 'text', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'credit_issue_date'), "{$a}.issue_date", 'date', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'reason_type'), "{$a}.reason_type", 'code:reasonType', $rel,
            ['filter' => true, 'options' => ['RETURN', 'PRICE_CORRECTION', 'CANCEL_BY_CLIENT', 'CANCEL_BY_STORE', 'OTHER']] + $d);
        $this->field(self::k($rel, 'reason'), "{$a}.reason", 'text', $rel);
        $this->field(self::k($rel, 'subtotal'), "{$a}.subtotal", 'money', $rel);
        $this->field(self::k($rel, 'tax_total'), "{$a}.tax_total", 'money', $rel);
        $this->field(self::k($rel, 'shipping_amount'), "{$a}.shipping_amount", 'money', $rel);
        $this->field(self::k($rel, 'grand_total'), "{$a}.grand_total", 'money', $rel, $d);
        $this->field(self::k($rel, 'created_by'), self::userName("{$a}.created_by"), 'name', $rel);
    }

    /**
     * Delivery note fields (status derived like DeliveryService: cancelled, delivered, shipped, preparing).
     *
     * @param string|null $rel      Relation key.
     * @param string      $a        Alias.
     * @param bool        $defaults Mark number, status and dates as defaults.
     *
     * @return void
     */
    protected function deliveryFields(?string $rel, string $a, bool $defaults = false): void
    {
        $d      = ['default' => $defaults];
        $status = "(CASE WHEN {$a}.cancelled_at IS NOT NULL THEN 'CANCELLED' WHEN {$a}.delivered_at IS NOT NULL THEN 'DELIVERED' WHEN {$a}.shipped_at IS NOT NULL THEN 'SHIPPED' ELSE 'PREPARING' END)";
        $this->field(self::k($rel, 'delivery_number'), "{$a}.delivery_number", 'text', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'handover_number'), "{$a}.handover_number", 'text', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'delivery_status'), $status, 'code:deliveryStatus', $rel, ['filter' => true, 'options' => ['PREPARING', 'SHIPPED', 'DELIVERED', 'CANCELLED']] + $d);
        $this->field(self::k($rel, 'ship_date'), "{$a}.ship_date", 'date', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'shipment'), self::lookup('shipment', "{$a}.shipment_id"), 'text', $rel);
        $this->field(self::k($rel, 'shipping_address'), "{$a}.shipping_address", 'name', $rel);
        $this->field(self::k($rel, 'courier'), "{$a}.courier_name", 'name', $rel);
        $this->field(self::k($rel, 'tracking_number'), "{$a}.tracking_number", 'text', $rel);
        $this->field(self::k($rel, 'shipped_at'), "{$a}.shipped_at", 'datetime', $rel);
        $this->field(self::k($rel, 'delivered_at'), "{$a}.delivered_at", 'datetime', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'received_by'), "{$a}.received_by_name", 'name', $rel, $d);
        $this->field(self::k($rel, 'note'), "{$a}.note", 'text', $rel);
        $this->field(self::k($rel, 'cancel_reason'), "{$a}.cancel_reason", 'text', $rel);
    }

    /**
     * Product fields.
     *
     * @param string|null $rel      Relation key.
     * @param string      $a        Alias.
     * @param bool        $defaults Mark SKU, title, unit, price and active as defaults.
     *
     * @return void
     */
    protected function productFields(?string $rel, string $a, bool $defaults = false): void
    {
        $d = ['default' => $defaults];
        $this->field(self::k($rel, 'sku'), "{$a}.pl_sku", 'text', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'title'), "{$a}.pl_title", 'name', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'alias'), "{$a}.pl_alias", 'name', $rel);
        $this->field(self::k($rel, 'product_description'), "{$a}.pl_description", 'text', $rel);
        $this->field(self::k($rel, 'item_type'), "{$a}.pl_type", 'itemType', $rel, ['filter' => true, 'options' => ['GOODS', 'SERVICE']]);
        $this->field(self::k($rel, 'category'), self::lookup('product_category', "{$a}.category_id"), 'text', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'unit'), self::lookup('unit_of_measurement', "{$a}.unit_id", 'code'), 'text', $rel, $d);
        $this->field(self::k($rel, 'price'), "{$a}.pl_price", 'money', $rel, $d);
        $this->field(self::k($rel, 'price_incl_tax'), "{$a}.pl_price_incl_tax", 'bool', $rel);
        $this->field(self::k($rel, 'min_price'), "{$a}.pl_min_price", 'money', $rel, ['perm' => 'products.manage']);
        $this->field(self::k($rel, 'tax_code'), self::lookup('tax_rate', "{$a}.tax_rate_id", 'code'), 'text', $rel);
        $this->field(self::k($rel, 'is_active'), "{$a}.is_active", 'bool', $rel, ['filter' => true] + $d);
    }

    /**
     * Vendor fields (bank details need vendors.manage).
     *
     * @param string|null $rel      Relation key.
     * @param string      $a        Alias.
     * @param bool        $defaults Mark name, phone and city as defaults.
     *
     * @return void
     */
    protected function vendorFields(?string $rel, string $a, bool $defaults = false): void
    {
        $d = ['default' => $defaults];
        $this->field(self::k($rel, 'vendor_name'), "{$a}.vd_name", 'name', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'npwp'), "{$a}.npwp", 'text', $rel);
        $this->field(self::k($rel, 'is_pkp'), "{$a}.is_pkp", 'bool', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'address'), "{$a}.address", 'name', $rel);
        $this->field(self::k($rel, 'district'), "{$a}.district", 'name', $rel);
        $this->field(self::k($rel, 'city'), "{$a}.city", 'name', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'province'), "{$a}.province", 'name', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'phone'), "{$a}.phone", 'text', $rel, $d);
        $this->field(self::k($rel, 'whatsapp'), "{$a}.whatsapp", 'bool', $rel);
        $this->field(self::k($rel, 'email'), "{$a}.email", 'text', $rel);
        $this->field(self::k($rel, 'contact_name'), "{$a}.contact_name", 'name', $rel, $d);
        $this->field(self::k($rel, 'bank_name'), "{$a}.bank_name", 'name', $rel, ['perm' => 'vendors.manage']);
        $this->field(self::k($rel, 'bank_account_number'), "{$a}.bank_account_number", 'text', $rel, ['perm' => 'vendors.manage']);
        $this->field(self::k($rel, 'bank_account_name'), "{$a}.bank_account_name", 'name', $rel, ['perm' => 'vendors.manage']);
        $this->field(self::k($rel, 'payment_terms'), self::lookup('payment_terms', "{$a}.payment_term_id", 'code'), 'text', $rel);
        $this->field(self::k($rel, 'is_active'), "{$a}.is_active", 'bool', $rel, ['filter' => true]);
    }

    /**
     * Purchase order header fields (internal cost data).
     *
     * @param string|null $rel      Relation key.
     * @param string      $a        Alias.
     * @param bool        $defaults Mark number, dates, status and total as defaults.
     *
     * @return void
     */
    protected function purchaseOrderFields(?string $rel, string $a, bool $defaults = false): void
    {
        $d = ['default' => $defaults];
        $this->field(self::k($rel, 'po_number'), "{$a}.po_number", 'text', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'po_status'), "{$a}.status", 'code:poStatus', $rel, ['filter' => true, 'options' => ['DRAFT', 'SENT', 'PARTIALLY_RECEIVED', 'RECEIVED', 'CANCELLED']] + $d);
        $this->field(self::k($rel, 'order_date'), "{$a}.order_date", 'date', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'expected_date'), "{$a}.expected_date", 'date', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'confirmed_date'), "{$a}.confirmed_date", 'date', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'ship_to'), "{$a}.ship_to", 'code:shipTo', $rel, ['filter' => true, 'options' => ['STORE', 'CUSTOMER']]);
        $this->field(self::k($rel, 'ship_address'), "{$a}.ship_address", 'name', $rel);
        $this->field(self::k($rel, 'subtotal'), "{$a}.subtotal", 'money', $rel);
        $this->field(self::k($rel, 'tax_total'), "{$a}.tax_total", 'money', $rel);
        $this->field(self::k($rel, 'grand_total'), "{$a}.grand_total", 'money', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'vendor_reference'), "{$a}.vendor_reference", 'text', $rel);
        $this->field(self::k($rel, 'vendor_tax_invoice'), "{$a}.vendor_tax_invoice_number", 'text', $rel);
        $this->field(self::k($rel, 'sent_at'), "{$a}.sent_at", 'datetime', $rel);
        $this->field(self::k($rel, 'cancel_reason'), "{$a}.cancel_reason", 'text', $rel);
        $this->field(self::k($rel, 'notes'), "{$a}.notes", 'text', $rel);
        $this->field(self::k($rel, 'proposal_number'), "(SELECT xp.cpl_id FROM client_proposal_list xp WHERE xp.id = {$a}.proposal_id)", 'text', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'delivery_number'), "(SELECT xd.delivery_number FROM delivery_note xd WHERE xd.id = {$a}.delivery_note_id)", 'text', $rel);
        $this->field(self::k($rel, 'school_name'), "(SELECT xc.cl_organization_name FROM client_proposal_list xp JOIN customer_list xc ON xc.id = xp.customer_id WHERE xp.id = {$a}.proposal_id)", 'name', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'created_by'), self::userName("{$a}.created_by"), 'name', $rel);
    }

    /**
     * Item line fields (proposal, invoice, credit note and purchase order lines share the shape).
     *
     * @param string|null $rel      Relation key.
     * @param string      $a        Alias.
     * @param string      $qty      Quantity column.
     * @param bool        $defaults Mark title, quantity, price and totals as defaults.
     * @param bool        $incl     Table has the incl.-tax columns (not purchase order lines).
     *
     * @return void
     */
    protected function lineFields(?string $rel, string $a, string $qty, bool $defaults = false, bool $incl = true): void
    {
        $d = ['default' => $defaults];
        $this->field(self::k($rel, 'sku'), "COALESCE((SELECT pv.pv_sku FROM product_variant pv WHERE pv.id = {$a}.variant_id), (SELECT p.pl_sku FROM product_list p WHERE p.id = {$a}.product_id))", 'text', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'item_title'), "{$a}.item_title", 'name', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'item_description'), "{$a}.item_description", 'text', $rel);
        $this->field(self::k($rel, 'category'), "(SELECT pc.name FROM product_list p JOIN product_category pc ON pc.id = p.category_id WHERE p.id = {$a}.product_id)", 'text', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'item_type'), "{$a}.item_type", 'itemType', $rel, ['filter' => true, 'options' => ['GOODS', 'SERVICE']]);
        $this->field(self::k($rel, 'quantity'), "{$a}.{$qty}", 'qty', $rel, $d);
        $this->field(self::k($rel, 'unit'), "{$a}.unit_code", 'text', $rel, $d);
        $this->field(self::k($rel, 'unit_price'), "{$a}.unit_price", 'price', $rel, $d);
        $this->field(self::k($rel, 'price_base'), "{$a}.price_base", 'text', $rel);

        if ($incl) {
            $this->field(self::k($rel, 'unit_price_incl'), "{$a}.unit_price_incl", 'money', $rel);
        }

        $this->field(self::k($rel, 'discount_amount'), "{$a}.discount_amount", 'money', $rel);
        $this->field(self::k($rel, 'tax_code'), "{$a}.tax_code", 'text', $rel, ['filter' => true]);
        $this->field(self::k($rel, 'tax_rate'), "{$a}.tax_rate", 'rate', $rel);
        $this->field(self::k($rel, 'dpp_amount'), "COALESCE({$a}.dpp_amount, {$a}.line_total)", 'money', $rel);
        $this->field(self::k($rel, 'line_total'), "{$a}.line_total", 'money', $rel, ['filter' => true] + $d);
        $this->field(self::k($rel, 'tax_amount'), "{$a}.tax_amount", 'money', $rel, $d);
        $this->field(self::k($rel, 'total_incl'), "({$a}.line_total + {$a}.tax_amount)", 'money', $rel, $d);
    }
}
