<?php
$pageTitle = $pageTitle ?? '403 - ไม่มีสิทธิ์เข้าถึง | SiamFilm';
$errorMessage = $errorMessage ?? 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้';
require __DIR__ . '/header.php';
?>
<div class="row justify-content-center py-5">
  <div class="col-md-6 text-center">
    <div class="sf-card p-5">
      <div class="display-3 fw-bold text-warning mb-2">403</div>
      <h1 class="h4 mb-3">ไม่มีสิทธิ์เข้าถึง</h1>
      <p class="text-secondary mb-4"><?= e($errorMessage) ?></p>
      <a href="<?= e(base_url('index.php')) ?>" class="btn btn-sf-gold">กลับหน้าแรก</a>
    </div>
  </div>
</div>
<?php require __DIR__ . '/footer.php'; ?>
