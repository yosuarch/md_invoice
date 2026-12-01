<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;

/**
 * Products: one row per product (price list; preferred vendor cost with costs.view).
 */
class Products extends Dataset
{
    public function key(): string
    {
        return 'products';
    }

    public function icon(): string
    {
        return 'box-seam';
    }

    public function anyOf(): array
    {
        return ['products.view'];
    }

    protected function table(): string
    {
        return 'product_list';
    }

    protected function define(): void
    {
        $preferred = static fn (string $expr): string => "(SELECT {$expr} FROM product_vendor pv JOIN vendor_list v ON v.id = pv.vendor_id WHERE pv.product_id = b.id AND pv.variant_key = 0 AND v.deleted_at IS NULL ORDER BY pv.is_preferred DESC, pv.cost_price LIMIT 1)";

        $this->productFields(null, 'b', true);
        $this->field('variant_count', '(SELECT COUNT(*) FROM product_variant v WHERE v.product_id = b.id AND v.deleted_at IS NULL AND v.is_active = 1)', 'int', null, ['default' => true]);
        $this->field('created_at', 'b.created_at', 'datetime', null, ['filter' => true]);
        $this->field('preferred_vendor', $preferred('v.vd_name'), 'name', null, ['perm' => 'costs.view']);
        $this->field('cost_price', $preferred('pv.cost_price'), 'price', null, ['perm' => 'costs.view']);
        $this->field('cost_valid_until', $preferred('pv.valid_until'), 'date', null, ['perm' => 'costs.view']);
    }
}
