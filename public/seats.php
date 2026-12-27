<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$showtimeId = filter_input(INPUT_GET, 'showtime_id', FILTER_VALIDATE_INT);
if (!$showtimeId || $showtimeId <= 0) {
    redirect('');
}

$map = SeatService::getSeatMap($showtimeId);
if ($map === null) {
    http_response_code(404);
    $pageTitle = '404 | SiamFilm';
    require __DIR__ . '/../views/header.php';
    echo '<div class="sf-surface p-5 text-center mx-auto" style="max-width:480px;"><h1 class="h4 fw-semibold mb-3">' . e(t('seats.not_found')) . '</h1><a href="' . e(lang_url('')) . '" class="btn btn-sf-primary">' . e(t('common.back_home')) . '</a></div>';
    require __DIR__ . '/../views/footer.php';
    exit;
}

$showtime = $map['showtime'];
$rows = $map['rows'];
$isStarted = $showtime['is_started'];

$pageTitle = t('seats.title', ['movie' => $showtime['movie_title']]);
require __DIR__ . '/../views/header.php';
?>

<div class="mb-4">
  <a href="<?= e(lang_url('showtimes') . '?movie_id=' . (int) $showtime['movie_id']) ?>" class="sf-link small">
    &larr; <?= e(t('seats.back')) ?>
  </a>
</div>

<div class="sf-surface p-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <h1 class="h4 fw-semibold mb-1"><?= e($showtime['movie_title']) ?></h1>
      <div class="text-secondary small">
        <?= e($showtime['hall_name']) ?> &middot;
        <?= e(format_thai_date($showtime['starts_at'])) ?> &middot;
        <?= e(format_time($showtime['starts_at'])) ?> – <?= e(format_time($showtime['ends_at'])) ?> <?= e(t('common.time_unit')) ?>
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <div class="sf-price-chip">
        <span class="text-secondary"><?= e(t('common.standard')) ?></span>
        <strong class="ms-1">฿<?= number_format((float) $showtime['price_standard'], 0) ?></strong>
      </div>
      <div class="sf-price-chip">
        <span class="text-secondary"><?= e(t('common.vip')) ?></span>
        <strong class="ms-1">฿<?= number_format((float) $showtime['price_vip'], 0) ?></strong>
      </div>
      <?php if (!$isStarted): ?>
        <button
          type="button"
          id="btnRefreshSeats"
          class="btn btn-sf-secondary btn-sm"
          data-loading-text="<?= e(t('seats.refreshing')) ?>"
        >
          <?= e(t('seats.refresh')) ?>
        </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($isStarted): ?>
  <div class="sf-surface p-4 d-flex align-items-center justify-content-between flex-wrap gap-3 border-danger-subtle">
    <div>
      <div class="fw-semibold text-danger"><?= e(t('seats.started_title')) ?></div>
      <div class="small text-secondary"><?= e(t('seats.started_body')) ?></div>
    </div>
    <a href="<?= e(lang_url('showtimes') . '?movie_id=' . (int) $showtime['movie_id']) ?>" class="btn btn-sf-secondary btn-sm">
      <?= e(t('seats.other_showtimes')) ?>
    </a>
  </div>
<?php else: ?>
  <div id="seatAlert" class="alert alert-warning rounded-4 d-none" role="alert"></div>

  <!-- Seat Map -->
  <div class="sf-surface p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-center gap-3 small text-secondary mb-4">
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-standard"></span>
        <span><?= e(t('seats.legend_std')) ?></span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-vip"></span>
        <span><?= e(t('seats.legend_vip')) ?></span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-selected"></span>
        <span><?= e(t('seats.legend_selected')) ?></span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-held"></span>
        <span><?= e(t('seats.legend_held')) ?></span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-sold"></span>
        <span><?= e(t('seats.legend_sold')) ?></span>
      </div>
    </div>

    <div class="text-center mb-4">
      <div class="sf-screen-bar mx-auto"></div>
      <div class="small text-secondary mt-2"><?= e(t('seats.screen')) ?></div>
    </div>

    <div
      class="sf-seat-scroll"
      id="seatMapContainer"
      data-showtime-id="<?= (int) $showtime['id'] ?>"
      data-api-url="<?= e(lang_url('api/seats') . '?showtime_id=' . (int) $showtime['id']) ?>"
      data-max-seats="6"
      data-none-text="<?= e(t('seats.none_selected')) ?>"
      data-max-warning="<?= e(t('seats.max_warning', ['max' => 6])) ?>"
      data-taken-text="<?= e(t('seats.taken_refresh')) ?>"
      data-refresh-error="<?= e(t('seats.refresh_error')) ?>"
    >
      <div class="sf-seat-grid">
        <?php foreach ($rows as $rowLabel => $seats): ?>
          <div class="sf-seat-row">
            <div class="sf-row-label"><?= e($rowLabel) ?></div>
            <div class="sf-row-seats">
              <?php foreach ($seats as $seat): ?>
                <?php
                  $status = $seat['status'];
                  $isAvailable = ($status === 'available');
                  $classes = ['sf-seat'];
                  if ($status === 'sold') {
                      $classes[] = 'sf-seat-sold';
                  } elseif ($status === 'held') {
                      $classes[] = 'sf-seat-held';
                  } else {
                      $classes[] = $seat['seat_type'] === 'vip' ? 'sf-seat-vip' : 'sf-seat-standard';
                  }
                ?>
                <button
                  type="button"
                  class="<?= e(implode(' ', $classes)) ?>"
                  data-seat-id="<?= (int) $seat['id'] ?>"
                  data-label="<?= e($seat['label']) ?>"
                  data-type="<?= e($seat['seat_type']) ?>"
                  data-price="<?= e((string) $seat['price']) ?>"
                  data-status="<?= e($status) ?>"
                  aria-label="<?= e($seat['label']) ?>"
                  <?= $isAvailable ? '' : 'disabled' ?>
                >
                  <?= e($seat['label']) ?>
                </button>
              <?php endforeach; ?>
            </div>
            <div class="sf-row-label"><?= e($rowLabel) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="text-center text-secondary small mt-3 d-md-none">
      <?= e(t('seats.mobile_hint')) ?>
    </div>
  </div>

  <!-- Summary Bar -->
  <div class="sf-surface sf-summary-bar p-3 p-md-4">
    <form method="post" action="<?= e(lang_url('book')) ?>" id="bookingForm">
      <?= Csrf::input() ?>
      <input type="hidden" name="showtime_id" value="<?= (int) $showtime['id'] ?>">
      <div id="selectedSeatInputs"></div>

      <div class="row align-items-center g-3">
        <div class="col-md-5">
          <div class="small text-secondary">
            <?= e(t('seats.selected_count', ['count' => ''])) ?><span id="selectedCount" class="d-none">0</span>
          </div>
          <div id="selectedLabels" class="fw-semibold"><?= e(t('seats.none_selected')) ?></div>
        </div>
        <div class="col-md-3">
          <div class="small text-secondary"><?= e(t('seats.estimated_total')) ?></div>
          <div class="fs-5 fw-semibold">฿<span id="selectedTotal">0</span></div>
        </div>
        <div class="col-md-4 text-md-end">
          <?php if (Auth::check()): ?>
            <button type="submit" id="btnSubmitBooking" class="btn btn-sf-primary w-100 py-2" disabled>
              <?= e(t('seats.submit')) ?>
            </button>
          <?php else: ?>
            <a href="<?= e(lang_url('login')) ?>" class="btn btn-sf-primary w-100 py-2">
              <?= e(t('seats.login_to_book')) ?>
            </a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </div>

  <script src="<?= e(base_url('assets/js/seat_map.js')) ?>"></script>
<?php endif; ?>

<?php require __DIR__ . '/../views/footer.php'; ?>
