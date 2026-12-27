<div class="row justify-content-center py-4">
  <div class="col-md-6">
    <div class="sf-surface p-5 text-center">
      <h1 class="h4 fw-semibold mb-2"><?= e(t('book.error_title')) ?></h1>
      <p class="text-secondary mb-4"><?= e($error) ?></p>
      <div class="d-flex justify-content-center gap-2 flex-wrap">
        <?php if ($showtimeId > 0): ?>
          <a href="<?= e(lang_url('seats') . '?showtime_id=' . (int) $showtimeId) ?>" class="btn btn-sf-primary">
            <?= e(t('book.back_seats')) ?>
          </a>
        <?php endif; ?>
        <a href="<?= e(lang_url('')) ?>" class="btn btn-sf-secondary"><?= e(t('common.back_home')) ?></a>
      </div>
    </div>
  </div>
</div>
