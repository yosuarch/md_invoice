<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\InvoiceModel;
use App\Services\CalcPreview;
use App\Services\CalcSettings;
use App\Services\CreditNoteService;
use App\Services\DeliveryService;
use App\Services\DocumentTotals;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Live calculations for the forms (api/calc/*): the browser posts what was typed and shows the formatted result.
 * Read-only (nothing is saved or audited), so the routes are outside the CSRF check; each route has the
 * permission of its form, and record-based previews apply the record scope (404 when hidden).
 */
class Calc extends BaseController
{
    /**
     * Item table of a proposal / draft invoice: line amounts, price hints, minimum warnings and totals.
     *
     * @return ResponseInterface
     */
    public function lines(): ResponseInterface
    {
        return $this->json(function (): array {
            $date = (string) $this->request->getPost('date');
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : date('Y-m-d');
            $rows = $this->request->getPost('items');

            $customerId = (int) $this->request->getPost('customer_id');

            if ($customerId > 0) {
                $this->guardCustomer($customerId); // 404 for a school the user may not see
            }

            return CalcPreview::lines(is_array($rows) ? $rows : [], (string) $this->request->getPost('shipping_cost'), $date, null, [
                'customer_id'       => $customerId,
                'funding_source_id' => (int) $this->request->getPost('funding_source_id'),
            ]);
        });
    }

    /**
     * One row's price and discount in the other price base (excl. ↔ incl. tax).
     *
     * @return ResponseInterface
     */
    public function convert(): ResponseInterface
    {
        return $this->json(fn (): array => CalcPreview::convert(
            (array) $this->request->getPost(['unit_price', 'discount_amount', 'tax_rate', 'dpp_num', 'dpp_den', 'tax_formula']),
            (string) $this->request->getPost('to'),
        ));
    }

    /**
     * Credit note form of an invoice.
     *
     * @param int $invoiceId Invoice id.
     *
     * @return ResponseInterface
     */
    public function creditNote(int $invoiceId): ResponseInterface
    {
        $this->guardInvoice($invoiceId);

        return $this->json(function () use ($invoiceId): array {
            $invoice = $this->invoice($invoiceId);
            $lines   = $this->request->getPost('lines');

            return (new CreditNoteService())->preview($invoice, is_array($lines) ? $lines : [], (string) $this->request->getPost('shipping_amount'));
        });
    }

    /**
     * Payment form of an invoice: balance after the payment.
     *
     * @param int $invoiceId Invoice id.
     *
     * @return ResponseInterface
     */
    public function payment(int $invoiceId): ResponseInterface
    {
        $this->guardInvoice($invoiceId);

        return $this->json(function () use ($invoiceId): array {
            $rows     = $this->request->getPost('withholdings');
            $withheld = [];

            foreach (is_array($rows) ? $rows : [] as $row) {
                $withheld[] = (string) (is_array($row) ? ($row['amount'] ?? '') : '');
            }

            return CalcPreview::payment($this->invoice($invoiceId), (string) $this->request->getPost('amount'), $withheld);
        });
    }

    /**
     * Delivery form of an invoice: split totals per line.
     *
     * @param int $invoiceId Invoice id.
     *
     * @return ResponseInterface
     */
    public function deliverySplits(int $invoiceId): ResponseInterface
    {
        $this->guardInvoice($invoiceId);

        return $this->json(function () use ($invoiceId): array {
            $remaining = [];

            foreach ((new DeliveryService())->deliverableLines($invoiceId) as $line) {
                $remaining[(int) $line['id']] = (string) $line['remaining'];
            }

            $posted = $this->request->getPost('lines');

            return ['lines' => CalcPreview::deliverySplits($remaining, is_array($posted) ? $posted : [])];
        });
    }

    /**
     * Payment schedule editor: total of the percentages.
     *
     * @return ResponseInterface
     */
    public function stages(): ResponseInterface
    {
        return $this->json(function (): array {
            $rows     = $this->request->getPost('stages');
            $percents = [];

            foreach (is_array($rows) ? $rows : [] as $row) {
                $percents[] = (string) (is_array($row) ? ($row['percent'] ?? '') : '');
            }

            return CalcPreview::stages($percents);
        });
    }

    /**
     * Settings → Calculation: the worked examples with the settings chosen (not yet saved).
     *
     * @return ResponseInterface
     */
    public function settingsPreview(): ResponseInterface
    {
        return $this->json(function (): array {
            $settings = CalcSettings::fromProfile((array) $this->request->getPost(['calc_tax_mode', 'calc_rounding', 'calc_amount_decimals', 'calc_unit_decimals']));
            $result   = [];

            foreach (\App\Controllers\Settings\Calculation::examples() as $key => $lines) {
                $totals       = DocumentTotals::calculate($lines, '0', $settings);
                $result[$key] = [
                    'subtotal'    => format_idr($totals['subtotal'], 2),
                    'dpp_total'   => $totals['dpp_total'] !== null ? format_idr($totals['dpp_total'], 2) : null,
                    'tax_total'   => format_idr($totals['tax_total'], 2),
                    'grand_total' => format_idr($totals['grand_total'], 2),
                ];
            }

            return ['examples' => $result];
        });
    }

    /**
     * Settings → Tax rates: what a tax formula gives (tax on Rp 1.000.000 excl. tax, the price excl. tax of
     * Rp 1.000.000 incl. tax), or the error of the formula, with the rate and DPP factor typed in the form.
     *
     * @return ResponseInterface
     */
    public function taxFormula(): ResponseInterface
    {
        return $this->json(fn (): array => CalcPreview::taxFormula(
            (array) $this->request->getPost(['formula', 'rate', 'dpp_numerator', 'dpp_denominator']),
        ));
    }

    /**
     * Invoice row for a preview.
     *
     * @param int $invoiceId Invoice id.
     *
     * @return array<string, mixed>
     */
    private function invoice(int $invoiceId): array
    {
        $invoice = (new InvoiceModel())->find($invoiceId);

        if ($invoice === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $invoice;
    }

    /**
     * Run a preview and answer JSON; errors are logged and answered with 500 (the form shows "could not calculate").
     *
     * @param callable(): array<string, mixed> $build Builds the result.
     *
     * @return ResponseInterface
     */
    private function json(callable $build): ResponseInterface
    {
        try {
            return $this->response->setJSON($build());
        } catch (PageNotFoundException $e) {
            throw $e;
        } catch (Throwable $e) {
            log_message('error', 'Calculation preview: {message}', ['message' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['error' => lang('Js.calcFailed')]);
        }
    }
}
