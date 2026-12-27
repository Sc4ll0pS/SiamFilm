<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$showtimeId = filter_input(INPUT_GET, 'showtime_id', FILTER_VALIDATE_INT);
if (!$showtimeId || $showtimeId <= 0) {
    redirect('index.php');
}

$map = SeatService::getSeatMap($showtimeId);
if ($map === null) {
    http_response_code(404);
    $pageTitle = 'ไม่พบรอบฉาย | SiamFilm';
    require __DIR__ . '/../views/header.php';
    echo '<div class="sf-card p-5 text-center"><h1 class="h4 mb-3">ไม่พบรอบฉายที่ต้องการ</h1><a href="' . e(base_url('index.php')) . '" class="btn btn-sf-gold">กลับหน้าแรก</a></div>';
    require __DIR__ . '/../views/footer.php';
    exit;
}

$showtime = $map['showtime'];
$rows = $map['rows'];
$isStarted = $showtime['is_started'];

$pageTitle = 'เลือกที่นั่ง - ' . $showtime['movie_title'] . ' | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="mb-3">
  <a href="<?= e(base_url('showtimes.php?movie_id=' . (int) $showtime['movie_id'])) ?>" class="text-warning text-decoration-none small">
    &larr; กลับไปเลือกรอบฉาย
  </a>
</div>

<div class="sf-card p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <span class="badge bg-secondary mb-2"><?= e($showtime['hall_name']) ?></span>
      <h1 class="h4 fw-bold mb-1"><?= e($showtime['movie_title']) ?></h1>
      <div class="text-secondary small">
        วันที่ <?= e(format_thai_date($showtime['starts_at'])) ?>
        &bull; เวลา <?= e(format_time($showtime['starts_at'])) ?> - <?= e(format_time($showtime['ends_at'])) ?> น.
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <div class="sf-price-chip">
        <span class="text-secondary small">Standard</span>
        <strong class="ms-1">฿<?= number_format((float) $showtime['price_standard'], 0) ?></strong>
      </div>
      <div class="sf-price-chip sf-price-chip-vip">
        <span class="text-warning small">VIP</span>
        <strong class="ms-1">฿<?= number_format((float) $showtime['price_vip'], 0) ?></strong>
      </div>
      <?php if (!$isStarted): ?>
        <button type="button" id="btnRefreshSeats" class="btn btn-outline-light btn-sm">
          รีเฟรชผังที่นั่ง
        </button>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($isStarted): ?>
  <div class="alert alert-danger d-flex align-items-center justify-content-between flex-wrap gap-2" role="alert">
    <div>
      <strong>รอบฉายนี้เริ่มฉายแล้ว</strong> ไม่สามารถเลือกที่นั่งหรือทำการจองได้
    </div>
    <a href="<?= e(base_url('showtimes.php?movie_id=' . (int) $showtime['movie_id'])) ?>" class="btn btn-outline-light btn-sm">
      ดูรอบฉายอื่น
    </a>
  </div>
<?php else: ?>
  <div id="seatAlert" class="alert alert-warning d-none" role="alert"></div>

  <!-- Legend -->
  <div class="sf-card p-3 mb-4">
    <div class="d-flex flex-wrap justify-content-center gap-3 small">
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-standard"></span>
        <span>ว่าง (Standard)</span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-vip"></span>
        <span>ว่าง (VIP)</span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-selected"></span>
        <span>ที่นั่งที่เลือก</span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-held"></span>
        <span>ถูกล็อก (รอชำระเงิน)</span>
      </div>
      <div class="d-flex align-items-center gap-2">
        <span class="sf-legend-box sf-seat-sold"></span>
        <span>ขายแล้ว</span>
      </div>
    </div>
  </div>

  <!-- Seat Map -->
  <div class="sf-card p-3 p-md-4 mb-4">
    <div class="sf-screen-wrap text-center mb-4">
      <div class="sf-screen-bar mx-auto"></div>
      <div class="small text-secondary mt-2">จอภาพยนตร์ (SCREEN)</div>
    </div>

    <div
      class="sf-seat-scroll"
      id="seatMapContainer"
      data-showtime-id="<?= (int) $showtime['id'] ?>"
      data-api-url="<?= e(base_url('api/seats.php?showtime_id=' . (int) $showtime['id'])) ?>"
      data-max-seats="6"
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
                  aria-label="ที่นั่ง <?= e($seat['label']) ?> (<?= e($seat['seat_type']) ?>)"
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
      เลื่อนซ้าย-ขวาเพื่อดูผังที่นั่งทั้งหมดได้
    </div>
  </div>

  <!-- Booking Summary Bar -->
  <div class="sf-card sf-summary-bar p-3 p-md-4">
    <form method="post" action="<?= e(base_url('book.php')) ?>" id="bookingForm">
      <?= Csrf::input() ?>
      <input type="hidden" name="showtime_id" value="<?= (int) $showtime['id'] ?>">
      <div id="selectedSeatInputs"></div>

      <div class="row align-items-center g-3">
        <div class="col-md-5">
          <div class="small text-secondary">ที่นั่งที่เลือก (<span id="selectedCount">0</span> / 6 ที่นั่ง)</div>
          <div id="selectedLabels" class="fw-semibold text-white">ยังไม่ได้เลือกที่นั่ง</div>
        </div>
        <div class="col-md-3">
          <div class="small text-secondary">ราคารวมโดยประมาณ</div>
          <div class="fs-5 fw-bold text-warning">฿<span id="selectedTotal">0</span></div>
        </div>
        <div class="col-md-4 text-md-end">
          <?php if (Auth::check()): ?>
            <button type="submit" id="btnSubmitBooking" class="btn btn-sf-gold w-100 py-2" disabled>
              ดำเนินการจอง (ล็อก 5 นาที)
            </button>
          <?php else: ?>
            <a href="<?= e(base_url('login.php')) ?>" class="btn btn-outline-warning w-100 py-2">
              เข้าสู่ระบบเพื่อจองที่นั่ง
            </a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </div>

  <script src="<?= e(base_url('assets/js/seat_map.js')) ?>"></script>
<?php endif; ?>

<?php require __DIR__ . '/../views/footer.php'; ?>
