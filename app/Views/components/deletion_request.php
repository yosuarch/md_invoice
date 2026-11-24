<?php
/**
 * "Request deletion" for app administrators (records.delete_request) on a record page, or the pending badge.
 * Renders nothing when the user may not ask or the record cannot be deleted (in use, not a draft, ...).
 *
 * @var string               $type   DeletionService::TYPES key.
 * @var array<string, mixed> $record The record (with id).
 */

use App\Models\DeletionRequestModel;
use App\Services\DeletionService;

$recordId = (int) ($record['id'] ?? 0);
$pending  = $recordId > 0 && (user_can('records.delete_request') || user_can('records.delete_approve'))
    ? (new DeletionRequestModel())->pendingFor($type, $recordId) : null;
?>
<?php if ($pending !== null) : ?>
    <a href="<?= site_url('deletions') ?>" class="badge bg-warning text-dark text-decoration-none align-middle"><i class="bi bi-hourglass-split me-1"></i><?= lang('Deletions.pendingBadge') ?></a>
<?php elseif ($recordId > 0 && user_can('records.delete_request') && (new DeletionService())->isDeletable($type, $record)) : ?>
    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#request-deletion" <?= tip('deletionRequest') ?>><i class="bi bi-trash3 me-1"></i><?= lang('Deletions.request') ?></button>
    <?= view('components/reason_modal', [
        'id'     => 'request-deletion',
        'action' => site_url('deletions/request/' . $type . '/' . $recordId),
        'title'  => lang('Deletions.request'),
        'help'   => lang('Deletions.requestHelp'),
        'button' => lang('Deletions.request'),
    ]) ?>
<?php endif ?>
