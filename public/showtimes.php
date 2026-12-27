<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$movieId = filter_input(INPUT_GET, 'movie_id', FILTER_VALIDATE_INT);
if (!$movieId || $movieId <= 0) {
    redirect('index.php');
}

$movie = MovieRepository::findMovie($movieId);
if ($movie === null) {
    http_response_code(404);
    $pageTitle = 'ไม่พบภาพยนตร์ | SiamFilm';
    require __DIR__ . '/../views/header.php';
    echo '<div class="sf-card p-5 text-center"><h1 class="h4 mb-3">ไม่พบภาพยนตร์ที่ต้องการ</h1><a href="' . e(base_url('index.php')) . '" class="btn btn-sf-gold">กลับหน้าแรก</a></div>';
    require __DIR__ . '/../views/footer.php';
    exit;
}

$groupedShowtimes = MovieRepository::getUpcomingShowtimesGroupedByDate($movieId);
$pageTitle = $movie['title'] . ' - รอบฉาย | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="mb-3">
  <a href="<?= e(base_url('index.php')) ?>" class="text-warning text-decoration-none small">&larr; กลับไปรายการภาพยนตร์</a>
</div>

<div class="sf-card p-4 mb-4">
  <div class="row g-4 align-items-center">
    <div class="col-4 col-md-2">
      <img
        src="<?= e(poster_src($movie['poster_url'])) ?>"
        alt="<?= e($movie['title']) ?>"
        class="img-fluid rounded-3"
      >
    </div>
    <div class="col-8 col-md-10">
      <span class="badge text-bg-warning mb-2">รอบฉายที่ยังไม่เริ่ม</span>
      <h1 class="h3 fw-bold mb-1"><?= e($movie['title']) ?></h1>
      <div class="text-secondary">ความยาว <?= (int) $movie['duration_min'] ?> นาที</div>
    </div>
  </div>
</div>

<?php if (empty($groupedShowtimes)): ?>
  <div class="sf-card p-5 text-center">
    <p class="text-secondary mb-3">ยังไม่มีรอบฉายที่เปิดจองสำหรับภาพยนตร์เรื่องนี้</p>
    <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline-light btn-sm">ดูภาพยนตร์เรื่องอื่น</a>
  </div>
<?php else: ?>
  <div class="d-grid gap-4">
    <?php foreach ($groupedShowtimes as $dateKey => $showtimes): ?>
      <div class="sf-card p-4">
        <h2 class="h5 fw-bold text-warning mb-3"><?= e(format_thai_date($dateKey . ' 00:00:00')) ?></h2>
        <div class="row g-3">
          <?php foreach ($showtimes as $st): ?>
            <div class="col-md-6 col-lg-4">
              <div class="sf-showtime-card p-3 h-100 d-flex flex-column justify-content-between">
                <div>
                  <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fs-5 fw-bold text-white">
                      <?= e(format_time($st['starts_at'])) ?> - <?= e(format_time($st['ends_at'])) ?>
                    </span>
                    <span class="badge bg-secondary"><?= e($st['hall_name']) ?></span>
                  </div>
                  <div class="small text-secondary mb-3">
                    <div>Standard: <strong class="text-light">฿<?= number_format((float) $st['price_standard'], 0) ?></strong></div>
                    <div>VIP: <strong class="text-warning">฿<?= number_format((float) $st['price_vip'], 0) ?></strong></div>
                  </div>
                </div>
                <a
                  href="<?= e(base_url('seats.php?showtime_id=' . (int) $st['id'])) ?>"
                  class="btn btn-sf-gold btn-sm w-100"
                >
                  เลือกที่นั่ง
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
