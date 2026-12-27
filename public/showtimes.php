<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$movieId = filter_input(INPUT_GET, 'movie_id', FILTER_VALIDATE_INT);
if (!$movieId || $movieId <= 0) {
    redirect('');
}

$movie = MovieRepository::findMovie($movieId);
if ($movie === null) {
    http_response_code(404);
    $pageTitle = '404 | SiamFilm';
    require __DIR__ . '/../views/header.php';
    echo '<div class="sf-surface p-5 text-center mx-auto" style="max-width:480px;"><h1 class="h4 fw-semibold mb-3">' . e(t('showtimes.not_found')) . '</h1><a href="' . e(lang_url('')) . '" class="btn btn-sf-primary">' . e(t('common.back_home')) . '</a></div>';
    require __DIR__ . '/../views/footer.php';
    exit;
}

$groupedShowtimes = MovieRepository::getUpcomingShowtimesGroupedByDate($movieId);
$pageTitle = t('showtimes.title', ['movie' => $movie['title']]);
require __DIR__ . '/../views/header.php';
?>

<div class="mb-4">
  <a href="<?= e(lang_url('')) ?>" class="sf-link small">&larr; <?= e(t('showtimes.back')) ?></a>
</div>

<div class="sf-surface p-4 mb-4">
  <div class="row g-4 align-items-center">
    <div class="col-4 col-md-2">
      <img
        src="<?= e(poster_src($movie['poster_url'])) ?>"
        alt="<?= e($movie['title']) ?>"
        class="img-fluid rounded-4"
      >
    </div>
    <div class="col-8 col-md-10">
      <h1 class="sf-section-title mb-1"><?= e($movie['title']) ?></h1>
      <div class="text-secondary small">
        <?= e(t('common.minutes', ['min' => (int) $movie['duration_min']])) ?>
      </div>
    </div>
  </div>
</div>

<?php if (empty($groupedShowtimes)): ?>
  <div class="sf-surface p-5 text-center">
    <p class="text-secondary mb-3"><?= e(t('showtimes.empty')) ?></p>
    <a href="<?= e(lang_url('')) ?>" class="btn btn-sf-secondary btn-sm"><?= e(t('common.back_home')) ?></a>
  </div>
<?php else: ?>
  <div class="d-grid gap-4">
    <?php foreach ($groupedShowtimes as $dateKey => $showtimes): ?>
      <div class="sf-surface p-4">
        <h2 class="h6 fw-semibold text-secondary mb-3"><?= e(format_thai_date($dateKey . ' 00:00:00')) ?></h2>
        <div class="row g-3">
          <?php foreach ($showtimes as $st): ?>
            <div class="col-md-6 col-lg-4">
              <div class="sf-surface-subtle p-3 h-100 d-flex flex-column justify-content-between">
                <div>
                  <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fs-5 fw-semibold">
                      <?= e(format_time($st['starts_at'])) ?> – <?= e(format_time($st['ends_at'])) ?>
                    </span>
                    <span class="small text-secondary"><?= render_hall_name($st['hall_name']) ?></span>
                  </div>
                  <div class="small text-secondary mb-3 d-flex flex-wrap gap-3">
                    <span><?= e(t('common.standard')) ?> <strong class="text-body">฿<?= number_format((float) $st['price_standard'], 0) ?></strong></span>
                    <?php if ($st['has_vip']): ?>
                      <span><?= e(t('common.vip')) ?> <strong class="text-body">฿<?= number_format((float) $st['price_vip'], 0) ?></strong></span>
                    <?php endif; ?>
                    <?php if ($st['has_sofa']): ?>
                      <span><?= e(t('common.sofa')) ?> <strong class="text-body">฿<?= number_format((float) $st['price_sofa'], 0) ?></strong></span>
                    <?php endif; ?>
                  </div>
                </div>
                <a
                  href="<?= e(lang_url('seats') . '?showtime_id=' . (int) $st['id']) ?>"
                  class="btn btn-sf-primary btn-sm w-100"
                >
                  <?= e(t('showtimes.select_seats')) ?>
                </a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../views/footer.php'; ?>
