<?php
/**
 * Tasks: own tasks (every user); with tasks.assign also "assigned by me", everyone's and an assignee filter.
 *
 * @var list<array<string, mixed>> $tasks
 * @var \CodeIgniter\Pager\Pager   $pager
 * @var array<string, mixed>       $filters   view, who, assignee, priority, q.
 * @var bool                       $canAssign
 * @var array<int, string>         $users     Assignees (tasks.assign only).
 */

use App\Controllers\Tasks;
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Tasks.title') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'tasks', 
    'title'    => lang('Tasks.title'),
    'subtitle' => lang($canAssign ? 'Tasks.subtitleManager' : 'Tasks.subtitle'),
    'actions'  => '<a href="' . site_url('tasks/new') . '" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>' . esc(lang('Tasks.new')) . '</a>',
]) ?>

<form method="get" class="card shadow-sm mb-3" data-live-filter>
    <div class="card-body row g-2 align-items-end">
        <div class="col-6 col-md-2">
            <label for="view" class="form-label small mb-1"><?= lang('App.status') ?></label>
            <select class="form-select" id="view" name="view">
                <?php foreach (Tasks::VIEWS as $key => $label) : ?><option value="<?= $key ?>"<?= $filters['view'] === $key ? ' selected' : '' ?>><?= lang($label) ?></option><?php endforeach ?>
            </select>
        </div>
        <?php if ($canAssign) : ?>
            <div class="col-6 col-md-2">
                <label for="who" class="form-label small mb-1"><?= lang('Tasks.who') ?></label>
                <select class="form-select" id="who" name="who">
                    <?php foreach (['mine' => 'Tasks.whoMine', 'assigned' => 'Tasks.whoAssigned', 'all' => 'Tasks.whoAll'] as $key => $label) : ?><option value="<?= $key ?>"<?= $filters['who'] === $key ? ' selected' : '' ?>><?= lang($label) ?></option><?php endforeach ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="assignee" class="form-label small mb-1"><?= lang('Activities.assignedTo') ?></label>
                <select class="form-select" id="assignee" name="assignee">
                    <option value=""><?= lang('App.all') ?></option>
                    <?php foreach ($users as $uid => $uname) : ?><option value="<?= $uid ?>"<?= $filters['assignee'] === $uid ? ' selected' : '' ?>><?= esc($uname) ?></option><?php endforeach ?>
                </select>
            </div>
        <?php endif ?>
        <div class="col-6 col-md-2">
            <label for="priority" class="form-label small mb-1"><?= lang('Tasks.priority') ?></label>
            <select class="form-select" id="priority" name="priority">
                <option value=""><?= lang('App.all') ?></option>
                <?php foreach (\App\Models\ActivityModel::PRIORITIES as $p) : ?><option value="<?= $p ?>"<?= $filters['priority'] === $p ? ' selected' : '' ?>><?= esc(code_label('taskPriority', $p)) ?></option><?php endforeach ?>
            </select>
        </div>
        <div class="col-12 col-md">
            <label for="q" class="form-label small mb-1"><?= lang('App.search') ?></label>
            <input type="search" class="form-control" id="q" name="q" value="<?= esc($filters['q']) ?>" placeholder="<?= esc(lang('Tasks.searchHint'), 'attr') ?>">
        </div>
        <div class="col-12 col-md-auto">
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search"></i><span class="visually-hidden"><?= lang('App.filter') ?></span></button>
        </div>
    </div>
</form>

<div id="list-results">
    <div class="card shadow-sm mb-3">
        <div class="list-group list-group-flush">
            <?php foreach ($tasks as $t) : ?>
                <?= view('tasks/_item', ['t' => $t, 'returnTo' => 'tasks'], ['saveData' => false]) ?>
            <?php endforeach ?>
            <?php if ($tasks === []) : ?><div class="list-group-item small text-body-secondary text-center py-3"><?= lang('Tasks.none') ?></div><?php endif ?>
        </div>
    </div>
    <?= $pager->links('default', 'bootstrap') ?>
</div>

<?= $this->endSection() ?>
