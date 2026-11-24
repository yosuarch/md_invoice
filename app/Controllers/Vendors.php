<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\PaymentTermModel;
use App\Models\ProductVendorModel;
use App\Models\PurchaseOrderModel;
use App\Models\RegionModel;
use App\Models\VendorModel;
use CodeIgniter\HTTP\RedirectResponse;
use Throwable;

/**
 * Vendors (suppliers): list, page with product sources and purchase orders, create / edit / delete
 * (vendors.view / vendors.manage). Cost data is internal.
 */
class Vendors extends BaseController
{
    private const FIELDS = [
        'vd_name', 'npwp', 'is_pkp', 'address', 'district', 'city', 'province', 'phone', 'whatsapp', 'email', 'contact_name',
        'bank_name', 'bank_account_number', 'bank_account_name', 'payment_term_id', 'note', 'is_active',
    ];

    private VendorModel $model;

    public function __construct()
    {
        $this->model = new VendorModel();
    }

    /**
     * Searchable list.
     *
     * @return string
     */
    public function index(): string
    {
        $search  = trim((string) $this->request->getGet('q'));
        $status  = (string) $this->request->getGet('status');
        $vendors = $this->model->search($search, $status)->paginate(20);

        return view('vendors/index', ['vendors' => $vendors, 'pager' => $this->model->pager, 'search' => $search, 'status' => $status]);
    }

    /**
     * Vendor page: details, scorecard of the last 12 months and products supplied (costs.view), quotations / files,
     * latest purchase orders.
     *
     * @param int $id Vendor id.
     *
     * @return string
     */
    public function show(int $id): string
    {
        $vendor  = $this->findOr404($this->model, $id);
        $costs   = user_can('costs.view');
        $from    = date('Y-m-d', strtotime('-365 days'));

        return view('vendors/show', [
            'vendor'  => $vendor,
            'score'   => $costs ? (new \App\Services\VendorScore())->forVendor($id, $from, date('Y-m-d')) : null,
            'scoreFrom' => $from,
            'files'   => (new \App\Models\AttachmentModel())->forEntities(['vendor' => [$id]]),
            'term'    => $vendor['payment_term_id'] ? (new PaymentTermModel())->find($vendor['payment_term_id']) : null,
            'sources' => user_can('costs.view') ? (new ProductVendorModel())->forVendor($id) : [],
            'orders'  => (new PurchaseOrderModel())->search(['vendor' => (string) $id])->findAll(20),
            'inUse'   => $this->model->isInUse($id),
        ]);
    }

    /**
     * Create form.
     *
     * @return string
     */
    public function new(): string
    {
        return view('vendors/form', ['vendor' => [], 'terms' => $this->terms(), 'regions' => $this->regions([])]);
    }

    /**
     * Store a vendor.
     *
     * @return RedirectResponse
     */
    public function create(): RedirectResponse
    {
        $data = $this->postFields(self::FIELDS);

        if (($error = (new RegionModel())->chainError((string) $data['province'], (string) $data['city'], (string) $data['district'])) !== null) {
            return $this->backWithErrors($error);
        }

        try {
            $id = $this->model->insert($data);

            if ($id === false) {
                return $this->backWithErrors($this->model->errors());
            }
        } catch (Throwable $e) {
            return $this->failed($e, 'Vendor create');
        }

        return redirect()->to('vendors/' . $id)->with('message', lang('Vendors.created'));
    }

    /**
     * Edit form.
     *
     * @param int $id Vendor id.
     *
     * @return string
     */
    public function edit(int $id): string
    {
        $vendor = $this->findOr404($this->model, $id);

        return view('vendors/form', ['vendor' => $vendor, 'terms' => $this->terms(), 'inUse' => $this->model->isInUse($id), 'regions' => $this->regions($vendor)]);
    }

    /**
     * Update a vendor.
     *
     * @param int $id Vendor id.
     *
     * @return RedirectResponse
     */
    public function update(int $id): RedirectResponse
    {
        $vendor     = $this->findOr404($this->model, $id);
        $data       = $this->postFields(self::FIELDS);
        $data['id'] = $id;

        if (($error = (new RegionModel())->chainError((string) $data['province'], (string) $data['city'], (string) $data['district'], $vendor)) !== null) {
            return $this->backWithErrors($error);
        }

        try {
            if (! $this->model->update($id, $data)) {
                return $this->backWithErrors($this->model->errors());
            }
        } catch (Throwable $e) {
            return $this->failed($e, 'Vendor update');
        }

        return redirect()->to('vendors/' . $id)->with('message', lang('Vendors.updated'));
    }

    /**
     * Delete a vendor without purchase orders or product sources.
     *
     * @param int $id Vendor id.
     *
     * @return RedirectResponse
     */
    public function delete(int $id): RedirectResponse
    {
        $this->findOr404($this->model, $id);

        if ($this->model->isInUse($id)) {
            return redirect()->back()->with('error', lang('Vendors.inUse'));
        }

        try {
            $this->model->delete($id);
        } catch (Throwable $e) {
            return $this->failed($e, 'Vendor delete');
        }

        return redirect()->to('vendors')->with('message', lang('Vendors.deleted'));
    }

    /**
     * Region options for the address dropdowns (old input wins over the stored value).
     *
     * @param array<string, mixed> $vendor Stored vendor (empty on create).
     *
     * @return array<string, list<array{code: string, name: string}>>
     */
    private function regions(array $vendor): array
    {
        return (new RegionModel())->formOptions((string) old('province', $vendor['province'] ?? '', false), (string) old('city', $vendor['city'] ?? '', false));
    }

    /**
     * Payment terms for the select: id => "CODE (n days)".
     *
     * @return array<int, string>
     */
    private function terms(): array
    {
        $out = [];

        foreach ((new PaymentTermModel())->orderBy('due_days')->findAll() as $t) {
            $out[(int) $t['id']] = $t['code'] . ' (' . lang('Customers.days', [(int) $t['due_days']]) . ')';
        }

        return $out;
    }
}
