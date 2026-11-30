<?php
/**
 * Payment stages (termin) of a PROJECT contract: plan (draft, contracts.manage), then per stage: BAST, guarantee
 * (down payment), invoice.
 *
 * @var array<string, mixed>       $contract
 * @var list<array<string, mixed>> $stages      ContractStageModel::forContract().
 * @var array<int, string|null>    $stageBlocks Stage id => why it cannot be invoiced (language key) or null.
 * @var array<string, mixed>|null  $project     Approved project proposal.
 * @var array<string, mixed>       $stagePlan   ContractStageService::planAmounts() (amount per stage id, percent_total, complete).
 * @var bool                       $state       State money.
 */

use App\Models\ContractStageModel;

$cid    = (int) $contract['id'];
$draft  = $contract['status'] === 'DRAFT' && user_can('contracts.manage');
$manage = user_can('contracts.manage');
$value  = $project['grand_total'] ?? null;
$pct    = static fn ($v): string => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
$plan   = $stagePlan;
$sum    = $plan['percent_total'];
?>
<div class="card shadow-sm mb-3" id="stages">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between">
        <span><i class="bi bi-list-ol me-1"></i><?= lang('Contracts.stages') ?></span>
        <span class="small fw-normal<?= $plan['complete'] ? ' text-success' : ' text-danger' ?>"><?= esc(lang('Contracts.stagesTotal', [$pct($sum)])) ?></span>
    </div>
    <?php if ($draft) : ?>
        <form method="post" action="<?= site_url("contracts/{$cid}/stages") ?>" data-stage-plan data-calc-url="<?= site_url('api/calc/stages') ?>">
            <?= csrf_field() ?>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light small"><tr><th>#</th><th><?= lang('Contracts.stageKind') ?></th><th><?= lang('Contracts.stageTitle') ?></th><th style="width: 7rem"><?= lang('Contracts.stagePercent') ?></th><th style="width: 10rem"><?= lang('Contracts.stagePlanned') ?></th><th></th></tr></thead>
                    <tbody data-stage-rows>
                        <?php foreach (array_merge($stages, $stages === [] ? [['kind' => 'DOWN_PAYMENT', 'title' => lang('Contracts.defaultDownPayment', [], 'id'), 'percent' => '', 'planned_date' => null]] : []) as $i => $s) : ?>
                            <tr data-stage-row>
                                <td class="small text-body-secondary" data-stage-no><?= $i + 1 ?></td>
                                <td><select class="form-select form-select-sm" name="stages[<?= $i ?>][kind]" aria-label="<?= esc(lang('Contracts.stageKind'), 'attr') ?>">
                                    <?php foreach (ContractStageModel::KINDS as $k) : ?><option value="<?= $k ?>"<?= $s['kind'] === $k ? ' selected' : '' ?>><?= esc(code_label('stageKind', $k)) ?></option><?php endforeach ?></select></td>
                                <td><input type="text" class="form-control form-control-sm text-uppercase" name="stages[<?= $i ?>][title]" maxlength="128" value="<?= esc(up((string) $s['title']), 'attr') ?>" aria-label="<?= esc(lang('Contracts.stageTitle'), 'attr') ?>"></td>
                                <td><input type="number" class="form-control form-control-sm text-end" name="stages[<?= $i ?>][percent]" min="0" max="100" step="0.01" value="<?= esc((string) $s['percent'], 'attr') ?>" data-stage-percent aria-label="<?= esc(lang('Contracts.stagePercent'), 'attr') ?>"></td>
                                <td><input type="date" class="form-control form-control-sm" name="stages[<?= $i ?>][planned_date]" value="<?= esc((string) $s['planned_date'], 'attr') ?>" aria-label="<?= esc(lang('Contracts.stagePlanned'), 'attr') ?>"></td>
                                <td><button type="button" class="btn btn-link btn-sm text-danger p-0" data-stage-remove title="<?= esc(lang('App.remove'), 'attr') ?>" aria-label="<?= esc(lang('App.remove'), 'attr') ?>"><i class="bi bi-x-lg"></i></button></td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
            </div>
            <div class="card-body border-top d-flex flex-wrap gap-2 align-items-center">
                <button type="button" class="btn btn-sm btn-outline-primary" data-stage-add><i class="bi bi-plus-lg me-1"></i><?= lang('Contracts.addStage') ?></button>
                <button type="submit" class="btn btn-sm btn-primary"><?= lang('App.save') ?></button>
                <span class="small text-body-secondary ms-auto" data-stage-sum></span>
            </div>
            <div class="card-body border-top small text-body-secondary pt-2"><?= lang('Contracts.stagesHelp') ?></div>
        </form>
    <?php else : ?>
        <?php if ($project === null && in_array($contract['status'], ['ACTIVE'], true)) : ?>
            <div class="card-body small text-body-secondary border-bottom"><?= lang('Contracts.stagesNeedProject') ?></div>
        <?php endif ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0 table-stack">
                <thead class="table-light small"><tr><th><?= lang('Contracts.stageTitle') ?></th><th class="text-end"><?= lang('Contracts.stagePercent') ?></th><th class="text-end"><?= lang('Contracts.stageAmount') ?></th><th><?= lang('Contracts.stageHandover') ?></th><th><?= lang('Invoices.invoice') ?></th></tr></thead>
                <tbody>
                    <?php foreach ($stages as $s) : ?>
                        <?php $sid = (int) $s['id']; $block = $stageBlocks[$sid] ?? null ?>
                        <tr>
                            <td><span class="fw-semibold"><?= (int) $s['stage_no'] ?>. <?= esc(up($s['title'])) ?></span>
                                <div class="small text-body-secondary"><?= esc(code_label('stageKind', $s['kind'])) ?><?= $s['planned_date'] ? ' · ' . esc(format_date($s['planned_date'])) : '' ?></div>
                                <?php if ($s['kind'] === 'DOWN_PAYMENT') : ?>
                                    <div class="small"><?= lang('Contracts.guarantee') ?>: <?= esc($s['guarantee_reference'] ?: '-') ?>
                                        <?php if ($manage && empty($s['invoice_id'])) : ?><button type="button" class="btn btn-link btn-sm p-0 ms-1" data-bs-toggle="modal" data-bs-target="#guarantee-<?= $sid ?>"><?= lang('App.edit') ?></button><?php endif ?></div>
                                <?php endif ?></td>
                            <td class="text-end"><?= esc($pct($s['percent'])) ?> %</td>
                            <td class="text-end text-nowrap"><?= $plan['amounts'][$sid] !== null ? esc(format_idr($plan['amounts'][$sid], 0)) : '-' ?></td>
                            <td class="small">
                                <?php if (! empty($s['bast_number'])) : ?>
                                    <a href="<?= site_url("contracts/{$cid}/stages/{$sid}/bast") ?>" target="_blank" hx-boost="false" class="font-monospace"><?= esc($s['bast_number']) ?></a>
                                    <div class="text-body-secondary"><?= esc(format_date($s['bast_date'])) ?><?= $s['work_progress'] !== null ? ' · ' . esc($pct($s['work_progress'])) . ' %' : '' ?></div>
                                <?php elseif ($s['kind'] !== 'DOWN_PAYMENT' && $manage && in_array($contract['status'], ['ACTIVE', 'COMPLETED'], true)) : ?>
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#bast-<?= $sid ?>"><?= lang('Contracts.recordBast') ?></button>
                                <?php else : ?>-<?php endif ?>
                            </td>
                            <td class="small">
                                <?php if (! empty($s['invoice_id'])) : ?>
                                    <a href="<?= site_url('invoices/' . $s['invoice_id']) ?>" class="font-monospace"><?= esc(\App\Models\InvoiceModel::displayNumber(['id' => $s['invoice_id'], 'invoice_number' => $s['invoice_number']])) ?></a>
                                    <div><?= invoice_status_badge($s['invoice_status']) ?></div>
                                <?php elseif ($block === null && user_can('invoices.manage')) : ?>
                                    <form method="post" action="<?= site_url("contracts/{$cid}/stages/{$sid}/invoice") ?>" data-confirm="<?= esc(lang('Contracts.stageInvoiceConfirm'), 'attr') ?>"><?= csrf_field() ?>
                                        <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-receipt me-1"></i><?= lang('Contracts.createStageInvoice') ?></button></form>
                                <?php elseif ($block !== null) : ?>
                                    <span class="text-body-secondary"><?= esc(lang($block)) ?></span>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                    <?php if ($stages === []) : ?><tr><td colspan="5" class="text-center text-body-secondary small py-3"><?= lang('Contracts.noStages') ?></td></tr><?php endif ?>
                </tbody>
            </table>
        </div>
    <?php endif ?>
</div>

<?php if (! $draft && $manage) : ?>
    <?php foreach ($stages as $s) : ?>
        <?php $sid = (int) $s['id'] ?>
        <?php if ($s['kind'] === 'DOWN_PAYMENT' && empty($s['invoice_id'])) : ?>
            <div class="modal fade" id="guarantee-<?= $sid ?>" tabindex="-1" aria-labelledby="guarantee-<?= $sid ?>-title" aria-hidden="true">
                <div class="modal-dialog"><form method="post" action="<?= site_url("contracts/{$cid}/stages/{$sid}/guarantee") ?>" class="modal-content"><?= csrf_field() ?>
                    <div class="modal-header"><h2 class="modal-title fs-5" id="guarantee-<?= $sid ?>-title"><?= lang('Contracts.guarantee') ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('App.close'), 'attr') ?>"></button></div>
                    <div class="modal-body"><p class="small"><?= lang($state ? 'Contracts.guaranteeHelpState' : 'Contracts.guaranteeHelp') ?></p>
                        <label class="form-label small" for="g-<?= $sid ?>"><?= lang('Contracts.guaranteeReference') ?></label>
                        <input type="text" class="form-control" id="g-<?= $sid ?>" name="guarantee_reference" maxlength="128" value="<?= esc((string) $s['guarantee_reference'], 'attr') ?>"></div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= lang('App.cancel') ?></button><button type="submit" class="btn btn-primary"><?= lang('App.save') ?></button></div>
                </form></div>
            </div>
        <?php elseif ($s['kind'] !== 'DOWN_PAYMENT' && empty($s['bast_number'])) : ?>
            <div class="modal fade" id="bast-<?= $sid ?>" tabindex="-1" aria-labelledby="bast-<?= $sid ?>-title" aria-hidden="true">
                <div class="modal-dialog modal-fullscreen-sm-down"><form method="post" action="<?= site_url("contracts/{$cid}/stages/{$sid}/bast") ?>" class="modal-content"><?= csrf_field() ?>
                    <div class="modal-header"><h2 class="modal-title fs-5" id="bast-<?= $sid ?>-title"><?= lang('Contracts.recordBast') ?> · <?= esc(up($s['title'])) ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('App.close'), 'attr') ?>"></button></div>
                    <div class="modal-body row g-2"><p class="small text-body-secondary col-12 mb-1"><?= lang($s['kind'] === 'RETENTION' ? 'Contracts.bastHelpFinal' : 'Contracts.bastHelp') ?></p>
                        <div class="col-6"><label class="form-label small" for="bd-<?= $sid ?>"><?= lang('App.date') ?></label><input type="date" class="form-control" id="bd-<?= $sid ?>" name="bast_date" max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required></div>
                        <div class="col-6"><label class="form-label small" for="bp-<?= $sid ?>"><?= lang('Contracts.workProgress') ?></label><input type="number" class="form-control" id="bp-<?= $sid ?>" name="work_progress" min="0" max="100" step="0.01"></div>
                        <div class="col-12"><label class="form-label small" for="br-<?= $sid ?>"><?= lang('Contracts.bastReceivedBy') ?></label><input type="text" class="form-control text-uppercase" id="br-<?= $sid ?>" name="bast_received_by" maxlength="128" value="<?= esc(up((string) $contract['client_signatory_name']), 'attr') ?>" required></div>
                        <div class="col-12"><label class="form-label small" for="bn-<?= $sid ?>"><?= lang('Contracts.notes') ?></label><textarea class="form-control" id="bn-<?= $sid ?>" name="bast_note" rows="2" maxlength="2000"></textarea></div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= lang('App.cancel') ?></button><button type="submit" class="btn btn-primary"><?= lang('App.save') ?></button></div>
                </form></div>
            </div>
        <?php endif ?>
    <?php endforeach ?>
<?php endif ?>
