<?php

declare(strict_types=1);

use App\Services\PurchaseOrderService;
use App\Services\VendorScore;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Store ↔ vendor relationship logic: scorecard (on time, delay, fill rate, confirmation), price changes,
 * due date, quote expiry and the WhatsApp message for a PO.
 *
 * @internal
 */
final class VendorScoreTest extends CIUnitTestCase
{
    /**
     * @param array<string, mixed> $over
     *
     * @return array<string, mixed>
     */
    private static function po(array $over): array
    {
        return $over + [
            'status' => 'RECEIVED', 'order_date' => '2026-11-01', 'expected_date' => '2026-11-10', 'confirmed_date' => null,
            'sent_at' => '2026-11-01 09:00:00', 'confirmed_at' => null, 'grand_total' => '1000000.00',
            'ordered_qty' => '10.000', 'received_qty' => '10.000', 'last_received_on' => '2026-11-09',
        ];
    }

    public function testScorecard(): void
    {
        $s = VendorScore::compute([
            self::po([]),                                                                                // on time
            self::po(['confirmed_date' => '2026-11-05', 'last_received_on' => '2026-11-08',             // late by 3 days (promise counts)
                'confirmed_at' => '2026-11-01 13:00:00']),
            self::po(['status' => 'PARTIALLY_RECEIVED', 'received_qty' => '4.000', 'last_received_on' => '2026-11-05',
                'expected_date' => '2026-11-15']),                                                       // open, past due on 11-20: late 5 days
            self::po(['status' => 'SENT', 'received_qty' => '0', 'expected_date' => '2026-11-30']),     // open, not due: not judged
            self::po(['status' => 'CANCELLED', 'grand_total' => '500000.00']),
            self::po(['status' => 'DRAFT']),                                                             // ignored
        ], '2026-11-20');

        $this->assertSame(5, $s['orders']);
        $this->assertSame(1, $s['cancelled']);
        $this->assertSame('4000000.00', $s['amount']);
        $this->assertSame(3, $s['due']);
        $this->assertSame(1, $s['on_time']);
        $this->assertSame(2, $s['late']);
        $this->assertSame(33.3, $s['on_time_rate']);
        $this->assertSame(4.0, $s['avg_delay_days']);  // (3 + 5) / 2
        $this->assertSame(80.0, $s['fill_rate']);      // 24 of 30
        $this->assertSame(1, $s['confirmed']);
        $this->assertSame(25.0, $s['confirm_rate']);   // 1 of 4 active
        $this->assertSame(4.0, $s['confirm_hours']);
    }

    public function testEmptyScorecard(): void
    {
        $s = VendorScore::compute([], '2026-11-20');

        $this->assertSame(0, $s['orders']);
        $this->assertNull($s['on_time_rate']);
        $this->assertNull($s['avg_delay_days']);
        $this->assertNull($s['fill_rate']);
        $this->assertNull($s['confirm_rate']);
    }

    public function testPriceChanges(): void
    {
        $rows = VendorScore::priceChanges([
            ['id' => 3, 'product_id' => 1, 'variant_id' => null, 'item_title' => 'semen', 'unit_code' => 'BAG', 'unit_price' => '66000.000000', 'order_date' => '2026-11-10'],
            ['id' => 1, 'product_id' => 1, 'variant_id' => null, 'item_title' => 'semen', 'unit_code' => 'BAG', 'unit_price' => '60000.000000', 'order_date' => '2026-10-01'],
            ['id' => 2, 'product_id' => 2, 'variant_id' => 5, 'item_title' => 'besi 10 mm', 'unit_code' => 'ROD', 'unit_price' => '80000.000000', 'order_date' => '2026-10-02'],
        ]);

        $this->assertCount(2, $rows);
        $this->assertSame('semen', $rows[0]['title']);
        $this->assertSame('60000.000000', $rows[0]['first']);
        $this->assertSame('66000.000000', $rows[0]['last']);
        $this->assertSame(10.0, $rows[0]['change']);
        $this->assertSame(2, $rows[0]['orders']);
        $this->assertSame(0.0, $rows[1]['change']);
    }

    public function testDueDateAndQuoteExpiry(): void
    {
        $this->assertSame('2026-11-05', PurchaseOrderService::dueDate(['confirmed_date' => '2026-11-05', 'expected_date' => '2026-11-10']));
        $this->assertSame('2026-11-10', PurchaseOrderService::dueDate(['confirmed_date' => null, 'expected_date' => '2026-11-10']));
        $this->assertNull(PurchaseOrderService::dueDate(['confirmed_date' => null, 'expected_date' => null]));

        $this->assertTrue(PurchaseOrderService::sourceExpired(['valid_until' => '2026-11-19'], '2026-11-20'));
        $this->assertFalse(PurchaseOrderService::sourceExpired(['valid_until' => '2026-11-20'], '2026-11-20'));
        $this->assertFalse(PurchaseOrderService::sourceExpired(['valid_until' => null], '2026-11-20'));
    }

    public function testWhatsappMessage(): void
    {
        $po = [
            'po_number' => 'PO/2026/11/0001', 'grand_total' => '1250000.00', 'expected_date' => '2026-11-30', 'confirmed_date' => null,
            'vd_name' => 'toko bangunan maju', 'vendor_contact' => 'budi', 'vendor_phone' => '0812-3456-7890', 'vendor_whatsapp' => 1,
        ];
        $text = PurchaseOrderService::whatsappMessage($po, 'warung sahabat');

        $this->assertStringContainsString('Yth. BUDI', $text);
        $this->assertStringContainsString('PO/2026/11/0001', $text);
        $this->assertStringContainsString('1.250.000', $text);
        $this->assertStringNotContainsString(',00', $text);
        $this->assertStringContainsString('30 November 2026', $text);
        $this->assertStringContainsString('WARUNG SAHABAT', $text);

        $url = PurchaseOrderService::whatsappUrl($po, 'warung sahabat');
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', (string) $url);
        $this->assertNull(PurchaseOrderService::whatsappUrl(['vendor_whatsapp' => 0] + $po, 'x'));
    }
}
