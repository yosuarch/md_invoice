<?php
/**
 * Activate / deactivate button for a product (Products::setActive). On the list it refreshes only #list-results.
 *
 * @var array<string, mixed> $product
 * @var string               $returnTo Path (with query) to come back to.
 * @var bool                 $inList   Small button that swaps only the list results.
 */
$active = (int) $product['is_active'] === 1;
$inList ??= false;
?>
<form action="<?= site_url('products/' . $product['id'] . '/active') ?>" method="post" class="d-inline"
      <?= $inList ? 'hx-target="#list-results" hx-select="#list-results" hx-swap="outerHTML"' : '' ?>>
    <?= csrf_field() ?>
    <input type="hidden" name="active" value="<?= $active ? '0' : '1' ?>">
    <input type="hidden" name="return_to" value="<?= esc($returnTo, 'attr') ?>">
    <?php if ($active) : ?>
        <button type="submit" class="btn btn-outline-secondary<?= $inList ? ' btn-sm' : '' ?>" <?= tip('productActive') ?>><i class="bi bi-toggle-off me-1"></i><?= lang('Products.deactivate') ?></button>
    <?php else : ?>
        <button type="submit" class="btn btn-outline-success<?= $inList ? ' btn-sm' : '' ?>" <?= tip('productActive') ?>><i class="bi bi-toggle-on me-1"></i><?= lang('Products.activate') ?></button>
    <?php endif ?>
</form>
