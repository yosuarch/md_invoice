<?php
/**
 * One task row (list group item): subject, links, due date, priority, assignee, "Mark done" and edit.
 *
 * @var array<string, mixed> $t        ActivityModel::withDetails() row with a due date.
 * @var string               $returnTo 'tasks' or '/' (dashboard).
 */

use App\Models\ActivityModel;
use App\Services\ActivityService;

$me       = (int) auth()->id();
$open     = ActivityModel::isOpen($t);
$today    = date('Y-m-d');
$overdue  = $open && $t['due_on'] < $today;
$dueToday = $open && $t['due_on'] === $today;
$tid      = (int) $t['id'];
$name     = static fn (?string $full, ?string $user): string => $full ? up($full) : (string) $user;
$byOther  = (int) ($t['created_by'] ?? 0) !== (int) ($t['assigned_to'] ?? 0);
?>
<div class="list-group-item activity-item<?= $open ? ' is-open' : '' ?><?= $overdue ? ' is-overdue' : '' ?>">
    <div class="d-flex gap-2">
        <span class="activity-icon<?= $open ? ' text-primary' : ' text-success' ?>"><i class="bi bi-<?= $open ? 'square' : 'check2-square' ?>"></i></span>
        <div class="flex-grow-1 min-w-0">
            <div class="d-flex flex-wrap justify-content-between gap-1">
                <div class="fw-semibold text-break">
                    <?php if ($t['priority'] === 'HIGH') : ?><span class="badge bg-danger me-1" <?= tip('taskHigh') ?>><?= esc(code_label('taskPriority', 'HIGH')) ?></span><?php endif ?>
                    <?= esc($t['subject']) ?>
                </div>
                <div class="small text-nowrap<?= $overdue ? ' text-danger fw-semibold' : ' text-body-secondary' ?>">
                    <?php if ($open) : ?>
                        <i class="bi bi-calendar-event me-1"></i><?= esc(lang('Activities.dueDate', [format_date($t['due_on'])])) ?><?= $overdue ? ' · ' . esc(lang('Activities.overdue')) : ($dueToday ? ' · ' . esc(lang('Activities.dueToday')) : '') ?>
                    <?php else : ?>
                        <i class="bi bi-check2-circle me-1 text-success"></i><?= esc(lang('Activities.doneOn', [format_date($t['done_at'], true)])) ?>
                    <?php endif ?>
                </div>
            </div>
            <div class="small text-body-secondary">
                <?php if ($t['customer_id']) : ?><a href="<?= site_url('customers/' . $t['customer_id']) ?>" class="text-reset"><i class="bi bi-building me-1"></i><?= esc(up((string) $t['customer_name'])) ?></a><?php else : ?><i class="bi bi-person-check me-1"></i><?= esc(lang('Tasks.personal')) ?><?php endif ?>
                <?php if ($t['proposal_id']) : ?> · <a href="<?= site_url('proposals/' . $t['proposal_id']) ?>" class="text-reset font-monospace"><?= esc(\App\Models\ProposalModel::displayNumber(['cpl_id' => $t['proposal_number'], 'id' => $t['proposal_id']])) ?></a><?php endif ?>
                <?php if ($t['invoice_id']) : ?> · <a href="<?= site_url('invoices/' . $t['invoice_id']) ?>" class="text-reset font-monospace"><?= esc($t['invoice_number']) ?></a><?php endif ?>
                · <?= esc(lang('Activities.for', [$name($t['assignee_name'], $t['assignee_username'])])) ?>
                <?php if ($byOther) : ?> · <?= esc(lang('Tasks.assignedBy', [$name($t['creator_name'], $t['creator_username'])])) ?><?php endif ?>
            </div>
            <?php if (! empty($t['notes'])) : ?><div class="small mt-1 text-break"><?= nl2br(esc($t['notes'])) ?></div><?php endif ?>
            <?php if (! $open && ! empty($t['outcome'])) : ?><div class="small mt-1 text-success-emphasis"><?= nl2br(esc($t['outcome'])) ?></div><?php endif ?>
            <?php if ($open) : ?>
                <details class="mt-2 activity-done">
                    <summary class="btn btn-sm btn-outline-success"><i class="bi bi-check2 me-1"></i><?= esc(lang('Activities.markDone')) ?></summary>
                    <form action="<?= site_url('tasks/' . $tid . '/complete') ?>" method="post" class="d-flex flex-wrap gap-2 mt-1">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_to" value="<?= esc($returnTo, 'attr') ?>">
                        <textarea class="form-control form-control-sm flex-grow-1" style="min-width: 12rem" name="outcome" rows="1" maxlength="5000" placeholder="<?= esc(lang('Activities.outcomeHint'), 'attr') ?>" aria-label="<?= esc(lang('Activities.outcome'), 'attr') ?>"></textarea>
                        <button type="submit" class="btn btn-sm btn-success"><?= esc(lang('Activities.done')) ?></button>
                    </form>
                </details>
            <?php endif ?>
        </div>
        <?php if (ActivityService::canEdit($t, $me)) : ?>
            <a href="<?= site_url('tasks/' . $tid . '/edit') ?>" class="btn btn-link btn-sm p-1 align-self-start" title="<?= esc(lang('App.edit'), 'attr') ?>" aria-label="<?= esc(lang('App.edit'), 'attr') ?>"><i class="bi bi-pencil"></i></a>
        <?php endif ?>
    </div>
</div>
