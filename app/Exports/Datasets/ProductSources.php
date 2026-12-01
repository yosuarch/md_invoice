<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;

/**
 * Product sources (internal cost data): one row per product / variant × vendor with the quoted cost.
 */
class ProductSources extends Dataset
{
    public function key(): string
    {
        return 'product_sources';
    }

    public function icon(): string
    {
        return 'diagram-3';
    }

    public function anyOf(): array
    {
        return ['vendors.view'];
    }

    public function allOf(): array
    {
        return ['costs.view'];
    }

    public function needsViewAll(): bool
    {
        return true;
    }

    protected function table(): string
    {
        return 'product_vendor';
    }

    public function conditions(): array
    {
        return [
            'EXISTS (SELECT 1 FROM product_list xp WHERE xp.id = b.product_id AND xp.deleted_at IS NULL)',
            'EXISTS (SELECT 1 FROM vendor_list xv WHERE xv.id = b.vendor_id AND xv.deleted_at IS NULL)',
        ];
    }

    protected function define(): void
    {
        $this->rel('product', 'product_list pr ON pr.id = b.product_id');
        $this->rel('vendor', 'vendor_list v ON v.id = b.vendor_id');
        $this->field('variant_sku', '(SELECT pv.pv_sku FROM product_variant pv WHERE pv.id = b.variant_id)', 'text', null, ['default' => true]);
        $this->field('variant_name', '(SELECT pv.pv_name FROM product_variant pv WHERE pv.id = b.variant_id)', 'name', null, ['default' => true]);
        $this->field('vendor_sku', 'b.vendor_sku', 'text');
        $this->field('cost_price', 'b.cost_price', 'price', null, ['default' => true]);
        $this->field('lead_time_days', 'b.lead_time_days', 'int');
        $this->field('quoted_on', 'b.quoted_on', 'date', null, ['filter' => true]);
        $this->field('cost_valid_until', 'b.valid_until', 'date', null, ['filter' => true, 'default' => true]);
        $this->field('expired', '(b.valid_until IS NOT NULL AND b.valid_until < CURDATE())', 'bool', null, ['filter' => true]);
        $this->field('is_preferred', 'b.is_preferred', 'bool', null, ['filter' => true, 'default' => true]);
        $this->productFields('product', 'pr');
        $this->vendorFields('vendor', 'v');
        $this->markDefault('product.sku', 'product.title', 'product.unit', 'product.price', 'vendor.vendor_name');
    }
}
