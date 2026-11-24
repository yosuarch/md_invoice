<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\DeletionRequestModel;
use App\Services\DeletionService;
use App\Services\ValidationFailed;
use CodeIgniter\HTTP\RedirectResponse;
use RuntimeException;
use Throwable;

/**
 * Deletion requests (four-eyes): app administrators ask (records.delete_request), another user decides
 * (records.delete_approve); approved deletions are listed in the trash and can be restored. See DeletionService.
 */
class Deletions extends BaseController
{
    /**
     * Requests: pending, decided, trash (approved and not restored).
     *
     * @return string
     */
    public function index(): string
    {
        $tab   = (string) $this->request->getGet('tab');
        $tab   = in_array($tab, ['pending', 'decided', 'trash'], true) ? $tab : 'pending';
        $model = (new DeletionRequestModel())->withUsers();

        match ($tab) {
            'pending' => $model->where('deletion_request.status', 'PENDING'),
            'decided' => $model->where('deletion_request.status !=', 'PENDING'),
            'trash'   => $model->where('deletion_request.status', 'APPROVED')->where('deletion_request.restored_at', null),
        };

        return view('deletions/index', [
            'tab'      => $tab,
            'requests' => $model->paginate(30),
            'pager'    => $model->pager,
            'pending'  => (new DeletionRequestModel())->where('status', 'PENDING')->countAllResults(),
            'userId'   => $this->userId(),
        ]);
    }

    /**
     * Ask to delete a record (reason required); back to the record.
     *
     * @param string $type TYPES key.
     * @param int    $id   Record id.
     *
     * @return RedirectResponse
     */
    public function create(string $type, int $id): RedirectResponse
    {
        $back = DeletionService::url($type, $id) ?: 'deletions';

        try {
            (new DeletionService())->request($type, $id, (string) $this->request->getPost('reason'), $this->userId());
        } catch (ValidationFailed $e) {
            return redirect()->to($back)->with('error', implode(' ', $e->errors));
        } catch (RuntimeException $e) {
            return redirect()->to($back)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Deletion request');
        }

        return redirect()->to($back)->with('message', lang('Deletions.requested'));
    }

    /**
     * Approve or reject (decision = approve | reject, note).
     *
     * @param int $id Request id.
     *
     * @return RedirectResponse
     */
    public function decide(int $id): RedirectResponse
    {
        $approve = $this->request->getPost('decision') === 'approve';

        return $this->run(fn () => (new DeletionService())->decide($id, $approve, (string) $this->request->getPost('note'), $this->userId()),
            lang($approve ? 'Deletions.approved' : 'Deletions.rejected'));
    }

    /**
     * Withdraw an own pending request.
     *
     * @param int $id Request id.
     *
     * @return RedirectResponse
     */
    public function cancel(int $id): RedirectResponse
    {
        return $this->run(fn () => (new DeletionService())->cancel($id, $this->userId()), lang('Deletions.cancelled'));
    }

    /**
     * Restore a deleted record.
     *
     * @param int $id Request id.
     *
     * @return RedirectResponse
     */
    public function restore(int $id): RedirectResponse
    {
        return $this->run(fn () => (new DeletionService())->restore($id, $this->userId()), lang('Deletions.restored'), 'trash');
    }

    /**
     * Run a service call and go back to the list.
     *
     * @param callable $call    Service call.
     * @param string   $message Success message.
     * @param string   $tab     Tab to return to.
     *
     * @return RedirectResponse
     */
    private function run(callable $call, string $message, string $tab = 'pending'): RedirectResponse
    {
        $to = 'deletions?tab=' . $tab;

        try {
            $call();
        } catch (ValidationFailed $e) {
            return redirect()->to($to)->with('error', implode(' ', $e->errors));
        } catch (RuntimeException $e) {
            return redirect()->to($to)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Deletion request action');
        }

        return redirect()->to($to)->with('message', $message);
    }
}
