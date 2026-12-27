<?php
use App\Core\Csrf;
use App\Core\SessionAuth;

$gridClasses = ['sf-seat-grid'];
if ($isIUltra) {
    $gridClasses[] = 'sf-hall-grid-iultra';
} elseif ($is4DXS) {
    $gridClasses[] = 'sf-hall-grid-4dxs';
}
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
        <?= render_hall_name($showtime['hall_name']) ?> &middot;
        <?= e(format_thai_date($showtime['starts_at'])) ?> &middot;
        <?= e(format_time($showtime['starts_at'])) ?> – <?= e(format_time($showtime['ends_at'])) ?> <?= e(t('common.time_unit')) ?>
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <div class="sf-price-chip">
        <span class="text-secondary"><?= e(t('common.standard')) ?></span>
        <strong class="ms-1">฿<?= number_format((float) $showtime['price_standard'], 0) ?></strong>
      </div>
      <?php if ($showtime['has_vip']): ?>
        <div class="sf-price-chip">
          <span class="text-secondary"><?= e(t('common.vip')) ?></span>
          <strong class="ms-1">฿<?= number_format((float) $showtime['price_vip'], 0) ?></strong>
        </div>
      <?php endif; ?>
      <?php if ($showtime['has_sofa']): ?>
        <div class="sf-price-chip">
          <span class="text-secondary"><?= e(t('common.sofa')) ?></span>
          <strong class="ms-1">฿<?= number_format((float) $showtime['price_sofa'], 0) ?></strong>
        </div>
      <?php endif; ?>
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

  <div class="sf-surface p-3 p-md-4 mb-4">
    <div class="d-flex flex-wrap justify-content-center gap-3 small text-secondary mb-3">
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-standard"></span>
        <span><?= e(t('seats.legend_std')) ?></span>
      </div>
      <?php if ($showtime['has_vip']): ?>
        <div class="d-flex align-items-center gap-2">
          <span class="sf-legend-box sf-seat-vip"></span>
          <span><?= e(t('seats.legend_vip')) ?></span>
        </div>
      <?php endif; ?>
      <?php if ($showtime['has_sofa']): ?>
        <div class="d-flex align-items-center gap-2">
          <span class="sf-legend-box sf-seat-sofa sf-legend-sofa"></span>
          <span><?= e(t('seats.legend_sofa')) ?></span>
        </div>
      <?php endif; ?>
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

    <div class="text-center small text-secondary mb-4">
      <?= e(t('seats.live_status')) ?>
    </div>

    <div class="text-center mb-4">
      <div class="sf-screen-bar mx-auto <?= $isIUltra ? 'sf-screen-iultra' : '' ?>"></div>
      <div class="small text-secondary mt-2"><?= e(t('seats.screen')) ?></div>
    </div>

    <div
      class="sf-seat-scroll"
      id="seatMapContainer"
      data-showtime-id="<?= (int) $showtime['id'] ?>"
      data-api-url="<?= e(lang_url('api/seats') . '?showtime_id=' . (int) $showtime['id']) ?>"
      data-max-seats="6"
      data-poll-ms="2000"
      data-none-text="<?= e(t('seats.none_selected')) ?>"
      data-max-warning="<?= e(t('seats.max_warning', ['max' => 6])) ?>"
      data-taken-text="<?= e(t('seats.taken_refresh')) ?>"
      data-taken-submit-text="<?= e(t('seats.taken_submit')) ?>"
      data-rechecking-text="<?= e(t('seats.rechecking')) ?>"
      data-refresh-error="<?= e(t('seats.refresh_error')) ?>"
    >
      <div class="<?= e(implode(' ', $gridClasses)) ?>">
        <?php $prevTier = null; ?>
        <?php foreach ($rows as $rowLabel => $seats): ?>
          <?php
            $rowTier = $seats[0]['seat_type'] ?? 'standard';
            $tierGapClass = ($prevTier !== null && $prevTier !== $rowTier) ? ' sf-tier-gap' : '';
            $prevTier = $rowTier;
          ?>
          <div class="sf-seat-row<?= $tierGapClass ?>">
            <div class="sf-row-label"><?= e($rowLabel) ?></div>
            <div class="sf-row-seats">
              <?php foreach ($seats as $seat): ?>
                <?php
                  $status = $seat['status'];
                  $type = $seat['seat_type'];
                  $seatNo = (int) $seat['seat_no'];
                  $isAvailable = ($status === 'available');
                  $classes = ['sf-seat'];
                  if ($type === 'sofa') {
                      $classes[] = 'sf-seat-sofa';
                  }
                  if ($status === 'sold') {
                      $classes[] = 'sf-seat-sold';
                  } elseif ($status === 'held') {
                      $classes[] = 'sf-seat-held';
                  } else {
                      if ($type === 'vip') {
                          $classes[] = 'sf-seat-vip';
                      } elseif ($type === 'standard') {
                          $classes[] = 'sf-seat-standard';
                      }
                  }
                  if ($isIUltra && (($type !== 'sofa' && $seatNo === 13) || ($type === 'sofa' && $seatNo === 6))) {
                      $classes[] = 'sf-center-aisle';
                  }
                  if ($is4DXS && in_array($seatNo, [4, 8], true)) {
                      $classes[] = 'sf-pod-gap';
                  }
                ?>
                <button
                  type="button"
                  class="<?= e(implode(' ', $classes)) ?>"
                  data-seat-id="<?= (int) $seat['id'] ?>"
                  data-label="<?= e($seat['label']) ?>"
                  data-type="<?= e($type) ?>"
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

    <div class="text-center text-secondary small mt-3">
      <?= e(t('seats.mobile_hint')) ?>
    </div>
  </div>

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
          <?php if (SessionAuth::check()): ?>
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
