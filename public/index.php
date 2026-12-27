<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$movies = [];
$dbError = null;

try {
    $movies = MovieRepository::getMoviesWithUpcomingShowtimes();
} catch (Throwable $e) {
    $dbError = t('error.db');
}

$pageTitle = t('home.title');
require __DIR__ . '/../views/header.php';
?>

<section class="text-center py-4 py-md-5 mb-4 mb-md-5">
  <h1 class="sf-display mb-3"><?= e(t('home.hero_title')) ?></h1>
  <p class="text-secondary fs-5 mx-auto mb-0" style="max-width: 560px;">
    <?= e(t('home.hero_subtitle')) ?>
  </p>
</section>

<div class="d-flex justify-content-between align-items-baseline mb-4">
  <h2 class="sf-section-title mb-0"><?= e(t('home.now_showing')) ?></h2>
  <span class="text-secondary small"><?= e(t('home.upcoming_only')) ?></span>
</div>

<?php if ($dbError !== null): ?>
  <div class="alert alert-danger rounded-4"><?= e($dbError) ?></div>
<?php elseif (empty($movies)): ?>
  <div class="sf-surface p-5 text-center text-secondary">
    <?= e(t('home.no_movies')) ?>
  </div>
<?php else: ?>
  <div class="row g-4">
    <?php foreach ($movies as $movie): ?>
      <div class="col-md-6 col-lg-4">
        <div class="sf-surface sf-movie-card h-100 d-flex flex-column overflow-hidden">
          <div class="sf-poster-wrap">
            <img
              src="<?= e(poster_src($movie['poster_url'])) ?>"
              alt="<?= e($movie['title']) ?>"
              class="sf-poster-img"
              loading="lazy"
            >
          </div>
          <div class="p-4 d-flex flex-column flex-grow-1">
            <h3 class="h5 fw-semibold mb-1"><?= e($movie['title']) ?></h3>
            <div class="text-secondary small mb-3">
              <?= e(t('common.minutes', ['min' => (int) $movie['duration_min']])) ?>
            </div>

            <div class="mb-4 flex-grow-1">
              <?php if (empty($movie['showtimes'])): ?>
                <div class="small text-secondary"><?= e(t('home.no_showtimes')) ?></div>
              <?php else: ?>
                <div class="d-flex flex-wrap gap-2">
                  <?php foreach (array_slice($movie['showtimes'], 0, 4) as $st): ?>
                    <a
                      href="<?= e(lang_url('seats') . '?showtime_id=' . (int) $st['id']) ?>"
                      class="sf-showtime-pill"
                      title="<?= e($st['hall_name']) ?> | <?= e(t('common.standard')) ?> ฿<?= number_format((float) $st['price_standard'], 0) ?> / <?= e(t('common.vip')) ?> ฿<?= number_format((float) $st['price_vip'], 0) ?>"
                    >
                      <span class="fw-semibold small"><?= e(format_time($st['starts_at'])) ?></span>
                      <span class="sf-pill-sub"><?= e(format_thai_date($st['starts_at'])) ?></span>
                    </a>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <a
              href="<?= e(lang_url('showtimes') . '?movie_id=' . (int) $movie['id']) ?>"
              class="btn btn-sf-secondary btn-sm w-100 mt-auto"
            >
              <?= e(t('home.all_showtimes', ['count' => count($movie['showtimes'])])) ?>
            </a>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../views/footer.php'; ?>
