<?php
$pageTitle = $pageTitle ?? t('error.forbidden_title');
$errorMessage = $errorMessage ?? t('error.forbidden_body');
require __DIR__ . '/header.php';
?>
<div class="row justify-content-center py-5">
  <div class="col-md-6 text-center">
    <div class="sf-surface p-5">
      <div class="display-4 fw-semibold text-dark mb-2">403</div>
      <h1 class="h4 fw-semibold mb-2"><?= e(t('error.forbidden_heading')) ?></h1>
      <p class="text-secondary mb-4"><?= e($errorMessage) ?></p>
      <a href="<?= e(lang_url('')) ?>" class="btn btn-sf-primary"><?= e(t('common.back_home')) ?></a>
    </div>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
