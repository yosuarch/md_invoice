<?php
/**
 * Contracts list.
 *
 * @var list<array<string, mixed>>         $contracts
 * @var array<int, array<string, mixed>>   $usage     Contract id => ContractService::usage().
 * @var \CodeIgniter\Pager\Pager           $pager
 * @var array<string, string>              $filters
 */

use App\Models\ContractModel;
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Contracts.title') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['help' => 'contracts', 
    'title'    => lang('Contracts.title'),
    'subtitle' => lang('Contracts.subtitle'),
    'actions'  => user_can('contracts.manage') ? '<a href="' . site_url('contracts/new') . '" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>' . esc(lang('Contracts.new')) . '</a>' : '',
]) ?>

<form method="get" class="card shadow-sm mb-3" data-live-filter>
    <div class="card-body row g-2 align-items-end">
        <div class="col-12 col-md-5">
            <label for="q" class="form-label small mb-1"><?= lang('App.search') ?></label>
            <input type="search" class="form-control" id="q" name="q" value="<?= esc($filters['q']) ?>" placeholder="<?= esc(lang('Contracts.searchHint'), 'attr') ?>">
        </div>
        <div class="col-6 col-md-3">
            <label for="status" class="form-label small mb-1"><?= lang('App.status') ?></label>
            <select class="form-select" id="status" name="status">
                <option value=""><?= lang('App.all') ?></option>
                <?php foreach (['DRAFT', 'APPROVED', 'ACTIVE', 'attention', 'expiring', 'expired', 'COMPLETED', 'TERMINATED'] as $s) : ?>
                    <option value="<?= $s ?>"<?= $filters['status'] === $s ? ' selected' : '' ?>><?= esc(match ($s) { 'expiring' => lang('Contracts.expiringSoon'), 'attention' => lang('Contracts.needsAttention'), default => code_label('contractStatus', strtoupper($s)) }) ?></option>
                <?php endforeach ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="party" class="form-label small mb-1"><?= lang('Contracts.party') ?></label>
            <select class="form-select" id="party" name="party">
                <option value=""><?= lang('App.all') ?></option>
                <?php foreach (ContractModel::PARTIES as $t) : ?><option value="<?= $t ?>"<?= $filters['party'] === $t ? ' selected' : '' ?>><?= esc(code_label('contractParty', $t)) ?></option><?php endforeach ?>
            </select>
        </div>
        <div class="col-12 col-md-auto">
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search"></i><span class="visually-hidden"><?= lang('App.filter') ?></span></button>
        </div>
    </div>
</form>

<div id="list-results">
    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 table-stack">
                <thead class="table-dark">
                    <tr>
                        <th><?= lang('Contracts.contract') ?></th>
                        <th><?= lang('Contracts.party') ?></th>
                        <th><?= lang('Contracts.validity') ?></th>
                        <th style="min-width: 12rem"><?= lang('Contracts.ceiling') ?></th>
                        <th><?= lang('App.status') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($contracts as $c) : ?>
                        <tr>
                            <td><a href="<?= site_url('contracts/' . $c['id']) ?>" class="fw-semibold font-monospace text-reset text-decoration-none"><?= esc(ContractModel::displayNumber($c)) ?></a>
                                <div class="small"><?= esc(up($c['title'])) ?></div>
                                <?php if ($c['scope_name']) : ?><div class="small text-body-secondary"><?= esc($c['scope_name']) ?></div><?php endif ?></td>
                            <td class="small"><?= esc(up((string) $c['party_label'])) ?>
                                <div class="text-body-secondary"><?= esc(code_label('contractParty', $c['party_type'])) ?></div></td>
                            <td class="small text-nowrap"><?= esc(format_date($c['start_date'])) ?> – <?= esc(format_date($c['end_date'])) ?></td>
                            <td><?= $usage[(int) $c['id']]['ceiling'] !== null ? view('contracts/_usage', ['usage' => $usage[(int) $c['id']], 'compact' => true], ['saveData' => false]) : '<span class="small text-body-secondary">' . esc(lang('Contracts.noValue')) . '</span>' ?></td>
                            <td><?= contract_status_badge(ContractModel::displayStatus($c)) ?></td>
                        </tr>
                    <?php endforeach ?>
                    <?php if ($contracts === []) : ?><tr><td colspan="5" class="text-center text-body-secondary small py-3"><?= lang('Contracts.none') ?></td></tr><?php endif ?>
                </tbody>
            </table>
        </div>
    </div>
    <?= $pager->links('default', 'bootstrap') ?>
</div>

<?= $this->endSection() ?>
