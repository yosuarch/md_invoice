<?php

declare(strict_types=1);

namespace App\Models;

/**
 * contract_price: agreed unit prices (excl. tax) of a contract per product / variant (variant_key = variant id or 0).
 * Changed through App\Services\ContractService (draft: freely; active: only by addendum). Audited, hard delete.
 */
class ContractPriceModel extends BaseModel
{
    protected $table          = 'contract_price';
    protected $useSoftDeletes = false;
    protected array $lowercase = [];
    protected $allowedFields  = ['contract_id', 'product_id', 'variant_id', 'variant_key', 'unit_price', 'note'];
    protected array $nullable = ['variant_id', 'note'];

    protected $validationRules = [
        'contract_id' => 'required|is_natural_no_zero',
        'product_id'  => 'required|is_natural_no_zero|is_not_unique[product_list.id]',
        'variant_id'  => 'permit_empty|is_natural_no_zero|is_not_unique[product_variant.id]',
        'unit_price'  => 'required|decimal|greater_than[0]',
        'note'        => 'permit_empty|max_length[255]',
    ];

    /**
     * Prices of a contract with product / variant names, SKU and unit.
     *
     * @param int $contractId Contract id.
     *
     * @return list<array<string, mixed>>
     */
    public function forContract(int $contractId): array
    {
        return $this->select('contract_price.*, product_list.pl_title, COALESCE(product_variant.pv_sku, product_list.pl_sku) AS sku,'
                . ' product_variant.pv_name, unit_of_measurement.code AS unit_code, product_list.pl_type')
            ->join('product_list', 'product_list.id = contract_price.product_id')
            ->join('product_variant', 'product_variant.id = contract_price.variant_id', 'left')
            ->join('unit_of_measurement', 'unit_of_measurement.id = product_list.unit_id', 'left')
            ->where('contract_price.contract_id', $contractId)
            ->orderBy('product_list.pl_title')->orderBy('product_variant.pv_name')
            ->findAll();
    }

    /**
     * Agreed prices of a contract: "productId:variantKey" => unit price.
     *
     * @param int $contractId Contract id.
     *
     * @return array<string, string>
     */
    public function priceMap(int $contractId): array
    {
        $out = [];

        foreach ($this->where('contract_id', $contractId)->findAll() as $p) {
            $out[$p['product_id'] . ':' . $p['variant_key']] = (string) $p['unit_price'];
        }

        return $out;
    }

    /**
     * Display title of a price row: "product - variant".
     *
     * @param array<string, mixed> $row forContract() row.
     *
     * @return string
     */
    public static function title(array $row): string
    {
        return up($row['pl_title'] . (! empty($row['pv_name']) ? ' - ' . $row['pv_name'] : ''));
    }
}
