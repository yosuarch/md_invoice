<?php
/**
 * Help index: the guides this user may read, grouped by section, with a live search over titles and summaries.
 *
 * @var array<string, array<string, mixed>> $topics   Visible topics (Config\Help).
 * @var list<string>                        $sections Section order.
 */
?>
<?= $this->extend('layouts/app_layout') ?>

<?= $this->section('title') ?><?= lang('Help.title') ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?= view('components/page_header', ['title' => lang('Help.title'), 'subtitle' => lang('Help.subtitle')]) ?>

<div class="mb-3" style="max-width: 32rem">
    <label for="help-search" class="visually-hidden"><?= lang('Help.search') ?></label>
    <input type="search" class="form-control" id="help-search" placeholder="<?= esc(lang('Help.search'), 'attr') ?>" autocomplete="off" data-help-search>
</div>

<?php foreach ($sections as $section) : ?>
    <?php $items = array_filter($topics, static fn (array $t): bool => $t['section'] === $section) ?>
    <?php if ($items === []) continue ?>
    <section class="mb-4" data-help-section>
        <h2 class="h6 text-uppercase text-body-secondary mb-2"><?= lang('Help.section_' . $section) ?></h2>
        <div class="row g-3">
            <?php foreach ($items as $key => $t) : ?>
                <div class="col-12 col-md-6 col-xl-4" data-help-card>
                    <a href="<?= site_url('help/' . $key) ?>" class="card shadow-sm h-100 text-decoration-none text-reset help-card">
                        <div class="card-body d-flex gap-3">
                            <i class="bi bi-<?= esc($t['icon'], 'attr') ?> fs-3 text-primary" aria-hidden="true"></i>
                            <div>
                                <div class="fw-semibold"><?= lang('Help.topic_' . $key) ?></div>
                                <div class="small text-body-secondary"><?= lang('Help.summary_' . $key) ?></div>
                            </div>
                        </div>
                    </a>
                </div>
            <?php endforeach ?>
        </div>
    </section>
<?php endforeach ?>
<p class="text-body-secondary small" data-help-empty hidden><?= lang('Help.noResults') ?></p>

<?= $this->endSection() ?>

<?= $this->section('pageScripts') ?>
<script>
(() => {
    const input = document.querySelector('[data-help-search]');
    if (!input || input.dataset.ready) {
        return;
    }
    input.dataset.ready = '1';
    input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        let shown = 0;
        document.querySelectorAll('[data-help-section]').forEach((section) => {
            let inSection = 0;
            section.querySelectorAll('[data-help-card]').forEach((card) => {
                const hit = q === '' || card.textContent.toLowerCase().includes(q);
                card.hidden = !hit;
                inSection += hit ? 1 : 0;
            });
            section.hidden = inSection === 0;
            shown += inSection;
        });
        document.querySelector('[data-help-empty]').hidden = shown > 0;
    });
})();
</script>
<?= $this->endSection() ?>
