<?php

declare(strict_types=1);

namespace Config;

use App\Exports\Datasets;
use CodeIgniter\Config\BaseConfig;

/**
 * Data export (Exports controller, App\Services\ExportService).
 * Every dataset is a class in app/Exports/Datasets/ (curated fields and to-one relations); the user picks fields,
 * order and filters. Titles are in Language/{id,en}/Exports.php (ds_<key>, dsText_<key>).
 */
class Exports extends BaseConfig
{
    /**
     * Most rows one export may contain (bigger exports ask for a narrower filter).
     */
    public int $maxRows = 100000;

    /**
     * Rows shown in the builder preview.
     */
    public int $previewRows = 20;

    /**
     * Rows read per database round trip while streaming a download.
     */
    public int $chunkSize = 1000;

    /**
     * Dataset groups (title key Exports.group_<key>) and their dataset classes, in menu order.
     *
     * @var array<string, list<class-string<\App\Exports\Dataset>>>
     */
    public array $groups = [
        'sales' => [
            Datasets\Proposals::class,
            Datasets\ProposalLines::class,
            Datasets\Agreements::class,
        ],
        'finance' => [
            Datasets\Invoices::class,
            Datasets\InvoiceLines::class,
            Datasets\InvoiceWithholdings::class,
            Datasets\Payments::class,
            Datasets\PaymentWithholdings::class,
            Datasets\Refunds::class,
            Datasets\CreditNotes::class,
            Datasets\CreditNoteLines::class,
        ],
        'delivery' => [
            Datasets\Deliveries::class,
            Datasets\DeliveryLines::class,
        ],
        'masterData' => [
            Datasets\Schools::class,
            Datasets\Contacts::class,
            Datasets\Products::class,
            Datasets\ProductVariants::class,
            Datasets\Vendors::class,
        ],
        'purchasing' => [
            Datasets\PurchaseOrders::class,
            Datasets\PurchaseOrderLines::class,
            Datasets\ProductSources::class,
        ],
    ];
}
