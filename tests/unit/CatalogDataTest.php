<?php

declare(strict_types=1);

use App\Database\Seeds\CatalogConstructionSeeder;
use App\Database\Seeds\CatalogStationerySeeder;
use App\Database\Seeds\LookupSeeder;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Sanity of the catalogue seeder data: units and categories exist in the lookup seed, titles are unique per
 * category, prices are set (on the product or on every variant), variant names are unique per product.
 *
 * @internal
 */
final class CatalogDataTest extends CIUnitTestCase
{
    /**
     * Lookup seed rows of a table.
     *
     * @param string $table Table name.
     *
     * @return list<string> Codes.
     */
    private function seededCodes(string $table): array
    {
        $method = new ReflectionMethod(LookupSeeder::class, 'data');
        $data   = $method->invoke((new ReflectionClass(LookupSeeder::class))->newInstanceWithoutConstructor());

        return array_column($data[$table], 'code');
    }

    /**
     * @return iterable<string, array{0: class-string}>
     */
    public static function catalogues(): iterable
    {
        yield 'construction' => [CatalogConstructionSeeder::class];
        yield 'stationery' => [CatalogStationerySeeder::class];
    }

    /**
     * @dataProvider catalogues
     *
     * @param class-string<\App\Database\Seeds\CatalogSeeder> $class Seeder class.
     */
    public function testCatalogueDataIsConsistent(string $class): void
    {
        $units      = $this->seededCodes('unit_of_measurement');
        $categories = $this->seededCodes('product_category');
        $items      = (new ReflectionClass($class))->newInstanceWithoutConstructor()->items();

        $this->assertNotEmpty($items);

        foreach ($items as $category => $list) {
            $this->assertContains($category, $categories);
            $titles = array_map(static fn (array $i): string => normalize_name($i[0]), $list);
            $this->assertSame(count($titles), count(array_unique($titles)), "Duplicate title in {$category}");

            foreach ($list as [$title, $unit, $price, $description, $variants]) {
                $this->assertContains($unit, $units, $title);
                $this->assertLessThanOrEqual(200, strlen($title));
                $this->assertNotSame('', trim($description), $title);

                if ($variants === []) {
                    $this->assertGreaterThan(0, $price, "{$title} needs a price");
                }

                foreach ($variants as $name => $variantPrice) {
                    $this->assertGreaterThan(0, $variantPrice, "{$title} / {$name}");
                    $this->assertLessThanOrEqual(128, strlen((string) $name));
                }

                $names = array_map(static fn ($n): string => normalize_name((string) $n), array_keys($variants));
                $this->assertSame(count($names), count(array_unique($names)), $title);
            }
        }
    }
}
