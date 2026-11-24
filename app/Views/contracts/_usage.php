<?php
/**
 * Ceiling bar of a contract: approved and in-negotiation call-offs against the budget ceiling.
 *
 * @var array<string, mixed> $usage ContractService::usage().
 * @var bool|null            $compact Small version for lists.
 */
$compact ??= false;
$ceiling  = (float) $usage['ceiling'];
$pct      = static fn (string $v): float => $ceiling > 0 ? min(100, round((float) $v * 100 / $ceiling, 1)) : 0;
$warn     = config('Contracts')->warnPercent;
$barClass = $usage['percent'] >= 100 ? 'bg-danger' : ($usage['percent'] >= $warn ? 'bg-warning' : 'bg-success');
?>
<div class="progress<?= $compact ? '' : ' mb-2' ?>" style="height: <?= $compact ? '0.5rem' : '1rem' ?>" role="progressbar" aria-label="<?= esc(lang('Contracts.ceilingUsed'), 'attr') ?>" aria-valuenow="<?= esc((string) $usage['percent'], 'attr') ?>" aria-valuemin="0" aria-valuemax="100">
    <div class="progress-bar <?= $barClass ?>" style="width: <?= $pct($usage['approved']) ?>%"></div>
    <div class="progress-bar bg-info" style="width: <?= $pct($usage['negotiating']) ?>%"></div>
</div>
<?php if ($compact) : ?>
    <div class="small text-body-secondary"><?= esc(lang('Contracts.usedOf', [number_format($usage['percent'], 1, ',', '.'), format_idr($usage['ceiling'], 0)])) ?></div>
<?php endif ?>
