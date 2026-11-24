<?php
/**
 * Below-minimum prices of a proposal: state, flagged lines, management decision (prices.override) and the log.
 *
 * @var array<string, mixed>       $proposal Proposal (price_approval).
 * @var list<array<string, mixed>> $items    Lines (min_price_at_entry).
 * @var list<array<string, mixed>> $priceLog ProposalPriceApprovalModel::forProposal() (newest first).
 * @var bool                       $canDecide prices.override.
 * @var int                        $pid      Proposal id.
 */
$state   = (string) ($proposal['price_approval'] ?? 'NONE');
$flagged = array_values(array_filter($items, static fn (array $i): bool => ($i['min_price_at_entry'] ?? null) !== null));

if ($state === 'NONE' || $flagged === []) {
    return;
}

$who = static fn (array $row): string => $row['full_name'] ? up($row['full_name']) : (string) ($row['username'] ?? '-');
$last = $priceLog[0] ?? null;
$tone = ['PENDING' => 'warning', 'REJECTED' => 'danger', 'APPROVED' => 'success'][$state] ?? 'secondary';
?>
<div class="card shadow-sm mb-3 border-<?= $tone ?>" id="price-approval">
    <div class="card-header bg-<?= $tone ?>-subtle fw-semibold d-flex justify-content-between align-items-center">
        <span><i class="bi bi-shield-exclamation me-1"></i><?= lang('Proposals.priceApprovalTitle') ?></span>
        <span class="badge bg-<?= $tone ?><?= $tone === 'warning' ? ' text-dark' : '' ?>"><?= esc(lang('Proposals.priceAction_' . ($state === 'PENDING' ? 'REQUESTED' : $state))) ?></span>
    </div>
    <div class="card-body small">
        <?php if ($state === 'PENDING') : ?>
            <p class="mb-2"><?= lang('Proposals.priceApprovalPendingText') ?></p>
        <?php elseif ($state === 'REJECTED') : ?>
            <p class="mb-2"><?= lang('Proposals.priceApprovalRejectedText') ?></p>
            <?php if ($last !== null && ! empty($last['note'])) : ?><div class="alert alert-danger py-2 mb-2"><?= nl2br(esc($last['note'])) ?></div><?php endif ?>
        <?php elseif ($last !== null) : ?>
            <p class="mb-2"><?= esc(lang('Proposals.priceApprovalApprovedText', [$who($last), format_date($last['created_at'], true)])) ?></p>
        <?php endif ?>

        <div class="table-responsive">
            <table class="table table-sm mb-2">
                <thead><tr><th><?= lang('App.description') ?></th><th class="text-end"><?= lang('Proposals.priceOnLine') ?></th><th class="text-end"><?= lang('Proposals.priceMinimum') ?></th></tr></thead>
                <tbody>
                    <?php foreach ($flagged as $f) : ?>
                        <?php $net = (float) $f['cpi_quantity'] > 0 ? bcdiv(bcsub(bcmul((string) $f['cpi_quantity'], (string) $f['unit_price'], 6), (string) $f['discount_amount'], 6), (string) $f['cpi_quantity'], 6) : (string) $f['unit_price'] ?>
                        <tr>
                            <td><?= esc(up($f['item_title'])) ?></td>
                            <td class="text-end text-danger text-nowrap"><?= esc(format_price($net)) ?></td>
                            <td class="text-end text-nowrap"><?= esc(format_idr($f['min_price_at_entry'])) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>

        <?php if ($canDecide && in_array($state, ['PENDING', 'REJECTED'], true)) : ?>
            <div class="d-flex flex-wrap gap-2">
                <form method="post" action="<?= site_url("proposals/{$pid}/prices") ?>" class="d-flex flex-wrap gap-2 align-items-start flex-grow-1">
                    <?= csrf_field() ?>
                    <input type="hidden" name="decision" value="approve">
                    <input type="text" name="note" class="form-control form-control-sm flex-grow-1" style="min-width: 12rem" maxlength="2000" placeholder="<?= esc(lang('Proposals.priceApproveNote'), 'attr') ?>" aria-label="<?= esc(lang('Proposals.priceApproveNote'), 'attr') ?>">
                    <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check2-circle me-1"></i><?= lang('Proposals.approvePrices') ?></button>
                </form>
                <?php if ($state === 'PENDING') : ?>
                    <form method="post" action="<?= site_url("proposals/{$pid}/prices") ?>" class="d-flex flex-wrap gap-2 align-items-start flex-grow-1">
                        <?= csrf_field() ?>
                        <input type="hidden" name="decision" value="reject">
                        <input type="text" name="note" class="form-control form-control-sm flex-grow-1" style="min-width: 12rem" maxlength="2000" required placeholder="<?= esc(lang('Proposals.priceRejectReason'), 'attr') ?>" aria-label="<?= esc(lang('Proposals.priceRejectReason'), 'attr') ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-x-circle me-1"></i><?= lang('Proposals.rejectPrices') ?></button>
                    </form>
                <?php endif ?>
            </div>
        <?php endif ?>

        <?php if (count($priceLog) > 0) : ?>
            <details class="mt-2">
                <summary class="text-body-secondary"><?= lang('Proposals.priceLog') ?></summary>
                <ul class="list-unstyled mt-2 mb-0">
                    <?php foreach ($priceLog as $log) : ?>
                        <li class="mb-1">
                            <strong><?= esc(lang('Proposals.priceAction_' . $log['action'])) ?></strong>
                            · <?= esc(format_date($log['created_at'], true)) ?> · <?= esc($who($log)) ?>
                            <?php if (! empty($log['note'])) : ?><div class="text-break"><?= nl2br(esc($log['note'])) ?></div><?php endif ?>
                        </li>
                    <?php endforeach ?>
                </ul>
            </details>
        <?php endif ?>
    </div>
</div>
