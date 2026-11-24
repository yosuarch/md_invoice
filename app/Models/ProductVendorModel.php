<?php

declare(strict_types=1);

namespace App\Models;

/**
 * product_vendor: where a product (or one variant) can be bought and at which cost (excl. tax).
 * variant_key = variant id or 0 (part of the unique key, NULL cannot be). One preferred source per product / variant
 * (enforced in App\Services\PurchaseOrderService::saveSource()). Internal cost data (costs.view).
 */
class ProductVendorModel extends BaseModel
{
    protected $table          = 'product_vendor';
    protected $useSoftDeletes = false;
    protected $allowedFields  = ['product_id', 'variant_id', 'variant_key', 'vendor_id', 'vendor_sku', 'cost_price', 'lead_time_days', 'quoted_on', 'valid_until', 'is_preferred'];
    protected array $nullable = ['variant_id', 'vendor_sku', 'lead_time_days', 'quoted_on', 'valid_until'];

    protected $validationRules = [
        'product_id'     => 'required|is_natural_no_zero|is_not_unique[product_list.id]',
        'variant_id'     => 'permit_empty|is_natural_no_zero|is_not_unique[product_variant.id]',
        'vendor_id'      => 'required|is_natural_no_zero|is_not_unique[vendor_list.id]',
        'vendor_sku'     => 'permit_empty|max_length[64]',
        'cost_price'     => 'required|decimal|greater_than_equal_to[0]',
        'lead_time_days' => 'permit_empty|is_natural|less_than[1000]',
        'quoted_on'      => 'permit_empty|valid_date[Y-m-d]',
        'valid_until'    => 'permit_empty|valid_date[Y-m-d]',
        'is_preferred'   => 'permit_empty|in_list[0,1]',
    ];

    /**
     * Sources of a product with vendor and variant names.
     *
     * @param int $productId Product id.
     *
     * @return list<array<string, mixed>>
     */
    public function forProduct(int $productId): array
    {
        return $this->select('product_vendor.*, vendor_list.vd_name, product_variant.pv_name')
            ->join('vendor_list', 'vendor_list.id = product_vendor.vendor_id')
            ->join('product_variant', 'product_variant.id = product_vendor.variant_id', 'left')
            ->where('product_vendor.product_id', $productId)
            ->orderBy('product_vendor.variant_key')->orderBy('product_vendor.is_preferred', 'DESC')->orderBy('vendor_list.vd_name')
            ->findAll();
    }

    /**
     * Products a vendor supplies.
     *
     * @param int $vendorId Vendor id.
     *
     * @return list<array<string, mixed>>
     */
    public function forVendor(int $vendorId): array
    {
        return $this->select('product_vendor.*, product_list.pl_title, product_list.pl_sku, product_variant.pv_name, unit_of_measurement.code AS unit_code')
            ->join('product_list', 'product_list.id = product_vendor.product_id')
            ->join('product_variant', 'product_variant.id = product_vendor.variant_id', 'left')
            ->join('unit_of_measurement', 'unit_of_measurement.id = product_list.unit_id', 'left')
            ->where('product_vendor.vendor_id', $vendorId)
            ->orderBy('product_list.pl_title')
            ->findAll();
    }
}
