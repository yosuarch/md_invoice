<?php

declare(strict_types=1);

namespace App\Exports\Datasets;

use App\Exports\Dataset;

/**
 * Product variants: one row per variant with its product.
 */
class ProductVariants extends Dataset
{
    public function key(): string
    {
        return 'product_variants';
    }

    public function icon(): string
    {
        return 'grid-3x2-gap';
    }

    public function anyOf(): array
    {
        return ['products.view'];
    }

    protected function table(): string
    {
        return 'product_variant';
    }

    public function conditions(): array
    {
        return ['b.deleted_at IS NULL', 'EXISTS (SELECT 1 FROM product_list xp WHERE xp.id = b.product_id AND xp.deleted_at IS NULL)'];
    }

    protected function define(): void
    {
        $this->rel('product', 'product_list pr ON pr.id = b.product_id');
        $this->field('variant_sku', 'b.pv_sku', 'text', null, ['filter' => true, 'default' => true]);
        $this->field('variant_name', 'b.pv_name', 'name', null, ['filter' => true, 'default' => true]);
        $this->field('variant_price', 'b.pv_price', 'money', null, ['default' => true]);
        $this->field('variant_min_price', 'b.pv_min_price', 'money', null, ['perm' => 'products.manage']);
        $this->field('is_active', 'b.is_active', 'bool', null, ['filter' => true, 'default' => true]);
        $this->field('sort_order', 'b.sort_order', 'int');
        $this->productFields('product', 'pr');
        $this->markDefault('product.sku', 'product.title', 'product.unit');
    }
}
