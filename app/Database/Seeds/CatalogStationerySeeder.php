<?php

declare(strict_types=1);

namespace App\Database\Seeds;

/**
 * Sample stationery catalogue (indicative prices, check before use). Run on demand:
 * php spark db:seed CatalogStationerySeeder (idempotent, see CatalogSeeder).
 */
class CatalogStationerySeeder extends CatalogSeeder
{
    /**
     * @return string
     */
    protected function dataFile(): string
    {
        return 'catalog_stationery.php';
    }
}
