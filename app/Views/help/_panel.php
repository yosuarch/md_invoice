<?php
/**
 * Guide fragment for the "?" side panel (fetched by app.js; no layout).
 *
 * @var string $topic
 * @var string $body Rendered guide.
 */
?>
<div data-help-title hidden><?= lang('Help.topic_' . $topic) ?></div>
<div class="help-content small"><?= $body ?></div>
<a href="<?= site_url('help/' . $topic) ?>" class="btn btn-sm btn-outline-primary mt-2"><i class="bi bi-box-arrow-up-right me-1"></i><?= lang('Help.openPage') ?></a>
