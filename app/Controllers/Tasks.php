<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ActivityModel;
use App\Models\CustomerModel;
use App\Models\InvoiceModel;
use App\Models\ProposalModel;
use App\Services\ActivityService;
use App\Services\ValidationFailed;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use RuntimeException;
use Throwable;

/**
 * Tasks (every staff user): own tasks with or without a school / proposal / invoice; users with tasks.assign
 * (management, app_admin) assign tasks to others and see everyone's. Tasks are crm_activity rows with a due date
 * (personal tasks have no school); rules in ActivityService, visibility in AccessScope::activities() / canActivity().
 */
class Tasks extends BaseController
{
    /** Status filters: key => label key. */
    public const VIEWS = ['open' => 'Tasks.viewOpen', 'overdue' => 'Tasks.viewOverdue', 'today' => 'Tasks.viewToday', 'done' => 'Tasks.viewDone', 'all' => 'Tasks.viewAll'];

    /** Fields posted by the task form. */
    private const FIELDS = ['subject', 'notes', 'due_on', 'priority', 'customer_id', 'proposal_id', 'invoice_id', 'assigned_to'];

    /**
     * Task list with filters.
     *
     * @return string
     */
    public function index(): string
    {
        $canAssign = $this->scope()->canAssignTasks();
        $who       = (string) $this->request->getGet('who');
        $filters   = [
            'view'     => array_key_exists((string) $this->request->getGet('view'), self::VIEWS) ? (string) $this->request->getGet('view') : 'open',
            'who'      => $canAssign && in_array($who, ['assigned', 'all'], true) ? $who : 'mine',
            'assignee' => $canAssign ? (int) $this->request->getGet('assignee') : 0,
            'priority' => in_array($this->request->getGet('priority'), ActivityModel::PRIORITIES, true) ? (string) $this->request->getGet('priority') : '',
            'q'        => trim((string) $this->request->getGet('q')),
        ];
        $model = new ActivityModel();
        $query = $this->scope()->activities($model->withDetails())->where('crm_activity.due_on IS NOT NULL', null, false);
        $today = date('Y-m-d');
        $me    = $this->userId();

        match ($filters['view']) {
            'open'    => $query->where('crm_activity.done_at', null),
            'overdue' => $query->where('crm_activity.due_on <', $today)->where('crm_activity.done_at', null),
            'today'   => $query->where('crm_activity.due_on', $today)->where('crm_activity.done_at', null),
            'done'    => $query->where('crm_activity.done_at IS NOT NULL', null, false),
            default   => $query,
        };

        match ($filters['who']) {
            'mine'     => $query->where('crm_activity.assigned_to', $me),
            'assigned' => $query->where('crm_activity.created_by', $me)->where('crm_activity.assigned_to !=', $me),
            default    => $query,
        };

        if ($filters['assignee'] > 0) {
            $query->where('crm_activity.assigned_to', $filters['assignee']);
        }

        if ($filters['priority'] !== '') {
            $query->where('crm_activity.priority', $filters['priority']);
        }

        if ($filters['q'] !== '') {
            $query->groupStart()->like('crm_activity.subject', $filters['q'])->orLike('crm_activity.notes', $filters['q'])->orLike('c.cl_organization_name', $filters['q'])->groupEnd();
        }

        $done = $filters['view'] === 'done' || $filters['view'] === 'all';
        $query->orderBy($done ? 'COALESCE(crm_activity.done_at, crm_activity.due_on)' : "crm_activity.priority = 'HIGH'", 'DESC', false);

        if (! $done) {
            $query->orderBy('crm_activity.due_on', 'ASC');
        }

        return view('tasks/index', [
            'tasks'     => $query->paginate(30),
            'pager'     => $model->pager,
            'filters'   => $filters,
            'canAssign' => $canAssign,
            'users'     => $canAssign ? ActivityService::assigneeOptions($me) : [],
        ]);
    }

    /**
     * New task form (?customer=, ?proposal=, ?invoice= preset a link).
     *
     * @return string
     */
    public function new(): string
    {
        $task = ['priority' => 'NORMAL', 'due_on' => date('Y-m-d'), 'assigned_to' => $this->userId()];

        foreach (['customer' => 'customer_id', 'proposal' => 'proposal_id', 'invoice' => 'invoice_id'] as $param => $field) {
            $value = (int) $this->request->getGet($param);

            if ($value > 0) {
                $task[$field] = $value;
            }
        }

        return $this->form($task);
    }

    /**
     * Create a task.
     *
     * @return RedirectResponse
     */
    public function create(): RedirectResponse
    {
        $data = $this->taskData();

        try {
            (new ActivityService())->save(null, $data, $this->userId());
        } catch (ValidationFailed $e) {
            return $this->backWithErrors($e->errors);
        } catch (Throwable $e) {
            return $this->failed($e, 'Task create');
        }

        return redirect()->to('tasks')->with('message', lang('Tasks.saved'));
    }

    /**
     * Edit form.
     *
     * @param int $id Task id.
     *
     * @return string
     */
    public function edit(int $id): string
    {
        return $this->form($this->findEditable($id));
    }

    /**
     * Save changes.
     *
     * @param int $id Task id.
     *
     * @return RedirectResponse
     */
    public function update(int $id): RedirectResponse
    {
        $task = $this->findEditable($id);
        $data = $this->taskData();
        $data['activity_type'] = $task['activity_type'];

        try {
            (new ActivityService())->save($id, $data, $this->userId());
        } catch (ValidationFailed $e) {
            return $this->backWithErrors($e->errors);
        } catch (Throwable $e) {
            return $this->failed($e, 'Task update');
        }

        return redirect()->to('tasks')->with('message', lang('Tasks.saved'));
    }

    /**
     * Mark a task done (outcome optional).
     *
     * @param int $id Task id.
     *
     * @return RedirectResponse
     */
    public function complete(int $id): RedirectResponse
    {
        $this->findVisible($id);
        $back = $this->backPath();

        try {
            (new ActivityService())->complete($id, (string) $this->request->getPost('outcome'), $this->userId());
        } catch (ValidationFailed $e) {
            return redirect()->to($back)->with('error', implode(' ', $e->errors));
        } catch (RuntimeException $e) {
            return redirect()->to($back)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e, 'Task complete');
        }

        return redirect()->to($back)->with('message', lang('Tasks.completed'));
    }

    /**
     * Delete (soft) a task.
     *
     * @param int $id Task id.
     *
     * @return RedirectResponse
     */
    public function delete(int $id): RedirectResponse
    {
        $this->findEditable($id);

        try {
            (new ActivityModel())->delete($id);
        } catch (Throwable $e) {
            return $this->failed($e, 'Task delete');
        }

        return redirect()->to('tasks')->with('message', lang('Tasks.deleted'));
    }

    /**
     * Render the form.
     *
     * @param array<string, mixed> $task Task (or defaults).
     *
     * @return string
     */
    private function form(array $task): string
    {
        $customerId = (int) (old('customer_id') ?? $task['customer_id'] ?? 0);
        $current    = isset($task['assigned_to']) ? (int) $task['assigned_to'] : null;

        return view('tasks/form', [
            'task'     => $task,
            'customer' => $customerId > 0 && $this->scope()->canCustomer($customerId) ? (new CustomerModel())->find($customerId) : null,
            'proposal' => ! empty($task['proposal_id']) && $this->scope()->canProposal((int) $task['proposal_id']) ? (new ProposalModel())->find($task['proposal_id']) : null,
            'invoice'  => ! empty($task['invoice_id']) && $this->scope()->canInvoice((int) $task['invoice_id']) ? (new InvoiceModel())->find($task['invoice_id']) : null,
            'users'    => ActivityService::assigneeOptions($this->userId(), $current),
            'canAssign' => $this->scope()->canAssignTasks(),
        ]);
    }

    /**
     * Posted task fields; links the user may not see are dropped.
     *
     * @return array<string, mixed>
     */
    private function taskData(): array
    {
        $data = $this->postFields(self::FIELDS);

        if ((int) $data['customer_id'] > 0 && ! $this->scope()->canCustomer((int) $data['customer_id'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ((int) $data['proposal_id'] > 0 && ! $this->scope()->canProposal((int) $data['proposal_id'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ((int) $data['invoice_id'] > 0 && ! $this->scope()->canInvoice((int) $data['invoice_id'])) {
            throw PageNotFoundException::forPageNotFound();
        }

        $data['activity_type'] = 'TASK';

        return $data;
    }

    /**
     * Where to go after completing (dashboard or task list).
     *
     * @return string
     */
    private function backPath(): string
    {
        return $this->request->getPost('return_to') === '/' ? '/' : 'tasks';
    }

    /**
     * Task visible to the user, or 404.
     *
     * @param int $id Task id.
     *
     * @return array<string, mixed>
     */
    private function findVisible(int $id): array
    {
        $task = (new ActivityModel())->find($id);

        if ($task === null || $task['due_on'] === null || ! $this->scope()->canActivity($task)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $task;
    }

    /**
     * Task the user may edit, or 404.
     *
     * @param int $id Task id.
     *
     * @return array<string, mixed>
     */
    private function findEditable(int $id): array
    {
        $task = $this->findVisible($id);

        if (! ActivityService::canEdit($task, $this->userId())) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $task;
    }
}
