<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Models\ProductCategoryModel;
use App\Models\ProductModel;
use App\Models\TaxRateModel;
use App\Models\UnitModel;
use App\Services\ProductService;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;
use RuntimeException;

/**
 * Base of the catalogue seeders (sample products with indicative prices). Not part of DatabaseSeeder:
 * run on demand after a backup, e.g. php spark db:seed CatalogConstructionSeeder.
 *
 * Idempotent: a product whose title already exists in its category (also soft-deleted) is skipped and never
 * overwritten, so edited prices stay. Products are created through ProductService (SKU from the SKU numbering,
 * audit log) with the PPN tax code and prices entered incl. tax. Products are created **inactive** (hidden from the
 * document pickers): the prices are indicative, so staff check each one (Products → Status: inactive) and switch it on.
 * Item type is GOODS unless the item gives SERVICE as its 6th element.
 */
abstract class CatalogSeeder extends Seeder
{
    /**
     * Data file in Seeds/data/ (returns category code => list of items).
     *
     * @return string File name without folder.
     */
    abstract protected function dataFile(): string;

    /**
     * Catalogue items: category code => list of [title, unit code, price, description, variants, type?].
     *
     * @return array<string, list<array{0: string, 1: string, 2: int|float, 3: string, 4: array<string, int|float>, 5?: string}>>
     */
    public function items(): array
    {
        return require __DIR__ . '/data/' . $this->dataFile();
    }

    /**
     * Create the missing products and their variants.
     *
     * @return void
     */
    public function run(): void
    {
        $this->call(LookupSeeder::class); // units and categories

        $categories = new ProductCategoryModel();
        $units      = new UnitModel();
        $tax        = (new TaxRateModel())->currentFor('PPN');
        $service    = new ProductService();
        $created    = 0;
        $skipped    = 0;

        foreach ($this->items() as $categoryCode => $items) {
            $categoryId = $categories->idForCode($categoryCode);

            foreach ($items as $item) {
                [$title, $unitCode, $price, $description, $variants] = $item;
                $name = normalize_name($title);

                if ($this->exists($categoryId, $name)) {
                    $skipped++;

                    continue;
                }

                $product = $service->create([
                    'pl_title'          => $name,
                    'pl_description'    => $description,
                    'pl_type'           => ($item[5] ?? 'GOODS') === 'SERVICE' ? 'SERVICE' : 'GOODS',
                    'category_id'       => $categoryId,
                    'unit_id'           => $units->idForCode($unitCode),
                    'pl_price'          => number_format((float) $price, 2, '.', ''),
                    'pl_price_incl_tax' => $tax === null ? 0 : 1,
                    'tax_rate_id'       => $tax['id'] ?? null,
                    'is_active'         => 0, // switched on after the price is checked
                ], null);

                $order = 1;

                foreach ($variants as $variant => $variantPrice) {
                    $service->saveVariant($product['id'], null, [
                        'pv_name'    => (string) $variant,
                        'pv_price'   => number_format((float) $variantPrice, 2, '.', ''),
                        'is_active'  => 1,
                        'sort_order' => $order++,
                    ], null, false);
                }

                $created++;
            }
        }

        if (is_cli()) {
            CLI::write(sprintf('%s: %d products created, %d already there.', static::class, $created, $skipped), 'green');
        }
    }

    /**
     * Whether a product with this (normalised) title exists in the category, including soft-deleted ones.
     *
     * @param int    $categoryId Category id.
     * @param string $title      Normalised title.
     *
     * @return bool
     */
    private function exists(int $categoryId, string $title): bool
    {
        return $this->db->table('product_list')->where(['category_id' => $categoryId, 'pl_title' => $title])->countAllResults() > 0;
    }
}
