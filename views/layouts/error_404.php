<?php
$pageTitle = $pageTitle ?? '404 | SiamFilm';
$errorMessage = $errorMessage ?? t('error.not_found');
require __DIR__ . '/header.php';
?>
<div class="row justify-content-center py-5">
  <div class="col-md-6 text-center">
    <div class="sf-surface p-5">
      <div class="display-4 fw-semibold text-body mb-2">404</div>
      <p class="text-secondary mb-4"><?= e($errorMessage) ?></p>
      <a href="<?= e(lang_url('')) ?>" class="btn btn-sf-primary"><?= e(t('common.back_home')) ?></a>
    </div>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
