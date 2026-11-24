<?php

declare(strict_types=1);

namespace App\Models;

/**
 * vendor_list: suppliers the store buys from (purchase orders). Names / addresses stored lower case.
 */
class VendorModel extends BaseModel
{
    protected $table         = 'vendor_list';
    protected array $lowercase = ['vd_name', 'address', 'district', 'city', 'province', 'contact_name', 'bank_name', 'bank_account_name'];
    protected $allowedFields = [
        'vd_name', 'npwp', 'is_pkp', 'address', 'district', 'city', 'province', 'phone', 'whatsapp', 'email', 'contact_name',
        'bank_name', 'bank_account_number', 'bank_account_name', 'payment_term_id', 'note', 'is_active',
    ];
    protected array $nullable = ['npwp', 'address', 'district', 'city', 'province', 'phone', 'email', 'contact_name', 'bank_name', 'bank_account_number', 'bank_account_name', 'payment_term_id', 'note'];
    protected array $referencedBy = ['purchase_order' => 'vendor_id', 'product_vendor' => 'vendor_id'];

    protected $validationRules = [
        'vd_name'             => 'required|max_length[150]',
        'npwp'                => 'permit_empty|npwp',
        'is_pkp'              => 'permit_empty|in_list[0,1]',
        'address'             => 'permit_empty|max_length[1000]',
        'district'            => 'permit_empty|max_length[100]',
        'city'                => 'permit_empty|max_length[100]',
        'province'            => 'permit_empty|max_length[100]',
        'phone'               => 'permit_empty|phone',
        'whatsapp'            => 'permit_empty|in_list[0,1]',
        'email'               => 'permit_empty|valid_email|max_length[255]',
        'contact_name'        => 'permit_empty|max_length[128]',
        'bank_name'           => 'permit_empty|max_length[64]',
        'bank_account_number' => 'permit_empty|max_length[32]|regex_match[/^[0-9 .\-]+$/]',
        'bank_account_name'   => 'permit_empty|max_length[128]',
        'payment_term_id'     => 'permit_empty|is_natural_no_zero|is_not_unique[payment_terms.id]',
        'note'                => 'permit_empty|max_length[5000]',
        'is_active'           => 'permit_empty|in_list[0,1]',
    ];

    /**
     * List query with search and status filter, with PO counts.
     *
     * @param string $search Matches name, NPWP, phone, city.
     * @param string $status '' | active | inactive.
     *
     * @return $this
     */
    public function search(string $search, string $status): self
    {
        $this->select('vendor_list.*, (SELECT COUNT(*) FROM purchase_order po WHERE po.vendor_id = vendor_list.id AND po.deleted_at IS NULL) AS po_count')
            ->orderBy('vendor_list.vd_name');

        if ($search !== '') {
            $this->groupStart()->like('vd_name', $search)->orLike('npwp', $search)->orLike('phone', $search)->orLike('city', $search)->groupEnd();
        }

        if ($status === 'active' || $status === 'inactive') {
            $this->where('vendor_list.is_active', $status === 'active' ? 1 : 0);
        }

        return $this;
    }

    /**
     * Active vendors for selects: id => name (upper case).
     *
     * @param int|null $include Vendor kept in the list even when inactive (current value).
     *
     * @return array<int, string>
     */
    public function activeOptions(?int $include = null): array
    {
        $this->select('id, vd_name')->groupStart()->where('is_active', 1);

        if ($include !== null) {
            $this->orWhere('id', $include);
        }

        $out = [];

        foreach ($this->groupEnd()->orderBy('vd_name')->findAll() as $row) {
            $out[(int) $row['id']] = up($row['vd_name']);
        }

        return $out;
    }
}
