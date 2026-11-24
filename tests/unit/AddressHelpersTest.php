<?php

declare(strict_types=1);

use App\Controllers\Settings\Company;
use App\Models\CompanyProfileModel;
use App\Models\RegionModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Address helpers: document place names, the document city check and the company address printed on documents.
 *
 * @internal
 */
final class AddressHelpersTest extends CIUnitTestCase
{
    public function testPlaceNameDropsRegencyPrefixes(): void
    {
        $this->assertSame('Minahasa Utara', RegionModel::placeName('Kabupaten Minahasa Utara'));
        $this->assertSame('Manado', RegionModel::placeName('Kota Manado'));
        $this->assertSame('Jakarta Pusat', RegionModel::placeName('Kota Administrasi Jakarta Pusat'));
        $this->assertSame('Kepulauan Seribu', RegionModel::placeName('Kabupaten Administrasi Kepulauan Seribu'));
        $this->assertSame('Kotamobagu', RegionModel::placeName('Kota Kotamobagu'));
    }

    public function testDocumentCityMustComeFromTheList(): void
    {
        $places = ['Sulawesi Utara' => ['Manado', 'Minahasa Utara']];

        $this->assertTrue(Company::documentCityAllowed('minahasa utara', $places, ''));
        $this->assertTrue(Company::documentCityAllowed('', $places, ''));
        $this->assertTrue(Company::documentCityAllowed('Likupang', $places, 'likupang')); // stored older value may stay
        $this->assertFalse(Company::documentCityAllowed('Likupang', $places, ''));
    }

    public function testCompanyFullAddress(): void
    {
        $this->assertSame(
            'Jalan Sukur - Likupang, Desa Dimembe Jaga 6, Kec. Dimembe, Kabupaten Minahasa Utara, Sulawesi Utara 95373',
            CompanyProfileModel::fullAddress(['address' => 'Jalan Sukur - Likupang, Desa Dimembe Jaga 6', 'district' => 'dimembe', 'city' => 'kabupaten minahasa utara', 'province' => 'sulawesi utara', 'postal_code' => '95373']),
        );
        $this->assertSame('Jalan Sukur', CompanyProfileModel::fullAddress(['address' => 'Jalan Sukur']));
        $this->assertSame('Manado, Sulawesi Utara', CompanyProfileModel::fullAddress(['address' => '', 'city' => 'manado', 'province' => 'sulawesi utara']));
    }
}
