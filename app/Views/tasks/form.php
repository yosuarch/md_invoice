<?php
/**
 * Task form: subject, notes, due date, priority, optional school / proposal / invoice, assignee (tasks.assign).
 *
 * @var array<string, mixed>      $task      Task (or defaults with id missing).
 * @var array<string, mixed>|null $customer  Linked school (visible).
 * @var array<string, mixed>|null $proposal  Linked proposal (visible).
 * @var array<string, mixed>|null $invoice   Linked invoice (visible).
 * @var array<int, string>        $users     Assignee options.
 * @var bool                      $canAssign
 */
$isEdit   = isset($task['id']);
$title    = $isEdit ? lang('Tasks.edit') : lang('Tasks.new');
$action   = $isEdit ? site_url('tasks/' . $task['id']) : site_url('tasks');
$schoolOk = user_can('customers.view') || user_can('proposals.manage');
$assignee = (int) (old('assigned_to') ?? $task['assigned_to'] ?? auth()->id());
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'tasks', 'title' => $title, 'breadcrumb' => [[lang('Tasks.title'), site_url('tasks')], [$title, '']]]) ?>

<form action="<?= $action ?>" method="post" novalidate id="task-form" data-customers-url="<?= site_url('api/customers') ?>">
    <?= csrf_field() ?>
    <div class="card shadow-sm mb-3" style="max-width: 860px">
        <div class="card-body row g-3">
            <div class="col-12">
                <label for="subject" class="form-label"><?= lang('Tasks.subject') ?> <span class="text-danger">*</span></label>
                <input type="text" class="form-control<?= invalid('subject') ?>" id="subject" name="subject" maxlength="200" required value="<?= esc(form_value('subject', $task)) ?>">
                <?= field_error('subject') ?>
            </div>
            <div class="col-6 col-md-4">
                <label for="due_on" class="form-label"><?= lang('Tasks.dueOn') ?> <span class="text-danger">*</span></label>
                <input type="date" class="form-control<?= invalid('due_on') ?>" id="due_on" name="due_on" required value="<?= esc(form_value('due_on', $task)) ?>">
                <?= field_error('due_on') ?>
            </div>
            <div class="col-6 col-md-3">
                <label for="priority" class="form-label"><?= lang('Tasks.priority') ?></label>
                <select class="form-select" id="priority" name="priority">
                    <?php foreach (\App\Models\ActivityModel::PRIORITIES as $p) : ?><option value="<?= $p ?>"<?= form_value('priority', $task) === $p ? ' selected' : '' ?>><?= esc(code_label('taskPriority', $p)) ?></option><?php endforeach ?>
                </select>
            </div>
            <div class="col-12 col-md-5">
                <label for="assigned_to" class="form-label"><?= lang('Activities.assignedTo') ?></label>
                <select class="form-select<?= invalid('assigned_to') ?>" id="assigned_to" name="assigned_to"<?= count($users) < 2 ? ' disabled' : '' ?>>
                    <?php foreach ($users as $uid => $uname) : ?><option value="<?= $uid ?>"<?= $assignee === $uid ? ' selected' : '' ?>><?= esc($uname) ?></option><?php endforeach ?>
                </select>
                <?php if (count($users) < 2) : ?><input type="hidden" name="assigned_to" value="<?= $assignee ?>"><?php endif ?>
                <?= field_error('assigned_to') ?>
                <?php if (! $canAssign) : ?><div class="form-text"><?= lang('Tasks.onlyOwn') ?></div><?php endif ?>
            </div>
            <div class="col-12">
                <label for="notes" class="form-label"><?= lang('Tasks.notes') ?></label>
                <textarea class="form-control<?= invalid('notes') ?>" id="notes" name="notes" rows="3" maxlength="5000"><?= esc(form_value('notes', $task)) ?></textarea>
                <?= field_error('notes') ?>
            </div>
            <div class="col-12">
                <label for="customer_search" class="form-label"><?= lang('Tasks.school') ?> <span class="text-body-secondary small">(<?= lang('Tasks.optional') ?>)</span></label>
                <input type="hidden" id="customer_id" name="customer_id" value="<?= (int) ($customer['id'] ?? 0) ?: '' ?>">
                <?php if ($schoolOk && $proposal === null && $invoice === null) : ?>
                    <div class="input-group">
                        <input type="text" class="form-control text-uppercase<?= invalid('customer_id') ?>" id="customer_search" autocomplete="off" placeholder="<?= esc(lang('Tasks.schoolHint'), 'attr') ?>" value="<?= esc($customer !== null ? up($customer['cl_organization_name']) : '') ?>">
                        <button type="button" class="btn btn-outline-secondary" id="customer_clear" title="<?= esc(lang('Tasks.noSchool'), 'attr') ?>" aria-label="<?= esc(lang('Tasks.noSchool'), 'attr') ?>"><i class="bi bi-x-lg"></i></button>
                    </div>
                    <div class="form-text"><?= lang('Tasks.schoolHelp') ?></div>
                <?php else : ?>
                    <div class="form-control-plaintext"><?= $customer !== null ? esc(up($customer['cl_organization_name'])) : esc(lang('Tasks.personal')) ?></div>
                <?php endif ?>
                <?= field_error('customer_id') ?>
                <?php if ($proposal !== null) : ?>
                    <input type="hidden" name="proposal_id" value="<?= (int) $proposal['id'] ?>">
                    <div class="small mt-1"><i class="bi bi-file-earmark-text me-1"></i><a href="<?= site_url('proposals/' . $proposal['id']) ?>"><?= esc(\App\Models\ProposalModel::displayNumber($proposal)) ?></a> · <?= esc(up($proposal['cpl_proposal_title'])) ?></div>
                <?php endif ?>
                <?php if ($invoice !== null) : ?>
                    <input type="hidden" name="invoice_id" value="<?= (int) $invoice['id'] ?>">
                    <div class="small mt-1"><i class="bi bi-receipt me-1"></i><a href="<?= site_url('invoices/' . $invoice['id']) ?>"><?= esc(\App\Models\InvoiceModel::displayNumber($invoice)) ?></a></div>
                <?php endif ?>
            </div>
        </div>
        <div class="card-footer bg-white d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i><?= lang('App.save') ?></button>
            <a href="<?= site_url('tasks') ?>" class="btn btn-outline-secondary"><?= lang('App.cancel') ?></a>
        </div>
    </div>
</form>
<?php if ($isEdit) : ?>
    <div style="max-width: 860px">
        <?= view('components/delete_button', ['action' => site_url('tasks/' . $task['id'] . '/delete'), 'label' => lang('Tasks.delete'), 'icon' => 'trash', 'confirm' => lang('Tasks.deleteConfirm')]) ?>
    </div>
<?php endif ?>

<?= $this->endSection() ?>

<?= $this->section('pageScripts') ?>
<script src="<?= asset_url('assets/js/task-form.js') ?>"></script>
<?= $this->endSection() ?>
