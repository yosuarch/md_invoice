<?php
/**
 * "Next steps" of an approved proposal: SPK (optional, one click with the prefilled values), invoice, contract
 * (optional). Each step shows its document once done.
 *
 * @var array<string, mixed>       $proposal   Proposal with details (status STORE_APPROVE).
 * @var array<string, mixed>|null  $agreement  SPK, if any.
 * @var list<array<string, mixed>> $invoices   Non-void invoices of the proposal.
 * @var array<string, mixed>|null  $contract   Linked contract.
 * @var bool                       $canInvoice User may create invoices.
 * @var bool                       $scheduled  The linked contract has a payment schedule (invoiced per stage).
 */

use App\Models\InvoiceModel;

$pid     = (int) $proposal['id'];
$manage  = user_can('proposals.manage');
$done    = static fn (bool $ok): string => $ok
    ? '<i class="bi bi-check-circle-fill text-success fs-5" aria-hidden="true"></i>'
    : '<i class="bi bi-circle text-body-tertiary fs-5" aria-hidden="true"></i>';
?>
<div class="card shadow-sm mb-3 border-success-subtle" id="next-steps">
    <div class="card-header bg-success-subtle fw-semibold"><i class="bi bi-signpost-split me-1"></i><?= lang('Proposals.nextSteps') ?></div>
    <ul class="list-group list-group-flush small">
        <?php /* 1. SPK (optional: only when the school uses the approved quotation as a work order) */ ?>
        <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
            <?= $done($agreement !== null) ?>
            <div class="me-auto">
                <div class="fw-semibold"><?= lang('Proposals.stepSpk') ?> <span class="badge text-bg-light border fw-normal"><?= lang('App.optional') ?></span></div>
                <div class="text-body-secondary"><?= $agreement !== null
                    ? esc($agreement['agreement_number']) . ' · ' . esc(format_date($agreement['agreement_date']))
                    : esc(lang('Proposals.stepSpkHelp')) ?></div>
            </div>
            <?php if ($agreement !== null) : ?>
                <a href="<?= print_url("proposals/{$pid}/agreement/pdf") ?>" target="_blank" hx-boost="false" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
                <?php if ($manage) : ?><a href="<?= site_url("proposals/{$pid}/agreement") ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil me-1"></i><?= lang('Proposals.editSpk') ?></a><?php endif ?>
            <?php elseif ($manage) : ?>
                <form action="<?= site_url("proposals/{$pid}/agreement/quick") ?>" method="post" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-primary" <?= tip('spkQuick') ?>><i class="bi bi-lightning-charge me-1"></i><?= lang('Proposals.createSpkQuick') ?></button>
                </form>
                <a href="<?= site_url("proposals/{$pid}/agreement") ?>" class="btn btn-sm btn-outline-primary"><?= lang('Proposals.createSpkForm') ?></a>
            <?php endif ?>
        </li>

        <?php /* 2. Invoice (per stage when the contract has a payment schedule) */ ?>
        <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
            <?= $done($invoices !== []) ?>
            <div class="me-auto">
                <div class="fw-semibold"><?= lang('Proposals.stepInvoice') ?></div>
                <div class="text-body-secondary">
                    <?php if ($invoices !== []) : ?>
                        <?php foreach ($invoices as $inv) : ?>
                            <a href="<?= site_url('invoices/' . $inv['id']) ?>" class="font-monospace fw-semibold me-1"><?= esc(InvoiceModel::displayNumber($inv)) ?></a><?= invoice_status_badge($inv['status_code']) ?>
                        <?php endforeach ?>
                    <?php elseif ($scheduled) : ?>
                        <?= esc(lang('Proposals.stepInvoiceStages')) ?>
                    <?php else : ?>
                        <?= esc(lang('Proposals.approvedCreateInvoice')) ?>
                    <?php endif ?>
                </div>
            </div>
            <?php if ($invoices === [] && $scheduled && $contract !== null) : ?>
                <a href="<?= site_url('contracts/' . $contract['id']) ?>#stages" class="btn btn-sm btn-outline-primary"><i class="bi bi-list-ol me-1"></i><?= lang('Proposals.openSchedule') ?></a>
            <?php elseif ($invoices === [] && $canInvoice) : ?>
                <form action="<?= site_url("proposals/{$pid}/invoice") ?>" method="post" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-receipt me-1"></i><?= lang('Proposals.createInvoice') ?></button>
                </form>
            <?php endif ?>
        </li>

        <?php /* 3. Contract (optional: repeat orders or a payment schedule) */ ?>
        <?php if ($contract !== null || user_can('contracts.manage')) : ?>
            <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
                <?= $done($contract !== null) ?>
                <div class="me-auto">
                    <div class="fw-semibold"><?= lang('Contracts.contract') ?> <span class="badge text-bg-light border fw-normal"><?= lang('App.optional') ?></span></div>
                    <div class="text-body-secondary"><?php if ($contract !== null) : ?>
                        <a href="<?= site_url('contracts/' . $contract['id']) ?>" class="font-monospace"><?= esc(\App\Models\ContractModel::displayNumber($contract)) ?></a>
                        <?= contract_status_badge(\App\Models\ContractModel::displayStatus($contract)) ?>
                    <?php else : ?><?= esc(lang('Proposals.stepContractHelp')) ?><?php endif ?></div>
                </div>
                <?php if ($contract === null) : ?>
                    <form method="post" action="<?= site_url('contracts/from-proposal/' . $pid) ?>" class="m-0" data-confirm="<?= esc(lang('Contracts.fromProposalConfirm'), 'attr') ?>">
                        <?= csrf_field() ?><input type="hidden" name="with_prices" value="1">
                        <button type="submit" class="btn btn-sm btn-outline-primary" <?= tip('contractFromOrder') ?>><i class="bi bi-file-earmark-ruled me-1"></i><?= lang('Contracts.createFromProposal') ?></button>
                    </form>
                <?php endif ?>
            </li>
        <?php endif ?>
    </ul>
</div>
