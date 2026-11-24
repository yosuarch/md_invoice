<?php

declare(strict_types=1);

namespace App\Database\Seeds;

/**
 * Sample construction catalogue (indicative prices, check before use). Run on demand:
 * php spark db:seed CatalogConstructionSeeder (idempotent, see CatalogSeeder).
 */
class CatalogConstructionSeeder extends CatalogSeeder
{
    /**
     * @return string
     */
    protected function dataFile(): string
    {
        return 'catalog_construction.php';
    }
}
