<?php
/**
 * Animated order pipeline on the dashboard: the order steps in sequence (open proposals → to approve → to invoice →
 * unpaid → to ship → on the way), each with its count, a link to its list and an optional warning (expiring,
 * below-minimum prices, past due). Connectors after a step with open work show moving dots. Pure CSS (app.css,
 * `.pf-*`); animations stop with prefers-reduced-motion. Steps come from Dashboard::pipelineFlow().
 *
 * @var list<array<string, mixed>> $flow Steps: dashboard card + `warn` (card or null) + `busy`.
 */
?>
<div class="card shadow-sm mb-3 pf">
    <div class="card-body">
        <ol class="pf-steps list-unstyled mb-0">
            <?php foreach ($flow as $i => $step) : ?>
                <?php $warn = $step['warn'] !== null && (int) $step['warn']['value'] > 0 ? $step['warn'] : null ?>
                <li class="pf-step<?= $step['busy'] ? ' is-busy' : '' ?>" style="--i: <?= (int) $i ?>">
                    <a href="<?= esc($step['url'], 'attr') ?>" class="pf-node"
                       aria-label="<?= esc($step['label'] . ': ' . $step['value'] . ($warn !== null ? ', ' . $warn['label'] . ': ' . $warn['value'] : ''), 'attr') ?>">
                        <span class="pf-icon"><i class="bi bi-<?= esc($step['icon'], 'attr') ?>" aria-hidden="true"></i></span>
                        <span class="pf-text">
                            <span class="pf-count"><?= esc((string) $step['value']) ?></span>
                            <span class="pf-label"><?= esc($step['label']) ?></span>
                            <?php if (! empty($step['note'])) : ?><span class="pf-note"><?= esc($step['note']) ?></span><?php endif ?>
                            <?php if ($warn !== null) : ?>
                                <span class="badge rounded-pill text-bg-<?= esc($warn['color'], 'attr') ?> pf-warn"><i class="bi bi-<?= esc($warn['icon'], 'attr') ?> me-1" aria-hidden="true"></i><?= esc((string) $warn['value']) ?> <?= esc($warn['label']) ?></span>
                            <?php endif ?>
                        </span>
                    </a>
                    <?php if ($i < count($flow) - 1) : ?><span class="pf-link" aria-hidden="true"></span><?php endif ?>
                </li>
            <?php endforeach ?>
        </ol>
    </div>
</div>
