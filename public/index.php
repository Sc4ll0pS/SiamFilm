<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$movies = [];
$dbError = null;

try {
    $movies = MovieRepository::getMoviesWithUpcomingShowtimes();
} catch (Throwable $e) {
    $dbError = 'ไม่สามารถโหลดรายการภาพยนตร์ได้ในขณะนี้ กรุณาตรวจสอบการเชื่อมต่อฐานข้อมูล';
}

$pageTitle = 'หน้าแรก | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<section class="sf-hero p-4 p-md-5 mb-4">
  <div class="row align-items-center g-4">
    <div class="col-lg-8">
      <span class="badge text-bg-warning mb-2">SiamFilm Cinema</span>
      <h1 class="display-6 fw-bold mb-3">จองตั๋วภาพยนตร์ออนไลน์ สะดวก รวดเร็ว ไม่ต้องรอคิว</h1>
      <p class="text-secondary mb-0">
        เลือกภาพยนตร์ รอบฉายที่ยังไม่เริ่ม และที่นั่งที่คุณต้องการได้ทันที พร้อมระบบล็อกที่นั่ง 5 นาที และตั๋ว QR Code
      </p>
    </div>
    <div class="col-lg-4 text-lg-end">
      <?php if (!Auth::check()): ?>
        <div class="d-flex flex-wrap gap-2 justify-content-lg-end">
          <a href="<?= e(base_url('register.php')) ?>" class="btn btn-sf-gold px-4">สมัครสมาชิก</a>
          <a href="<?= e(base_url('login.php')) ?>" class="btn btn-outline-light px-4">เข้าสู่ระบบ</a>
        </div>
      <?php else: ?>
        <div class="text-secondary small">ยินดีต้อนรับ</div>
        <div class="fs-5 fw-semibold text-warning"><?= e(Auth::user()['name']) ?></div>
      <?php endif; ?>
    </div>
  </div>
</section>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h2 class="h4 fw-bold mb-0">ภาพยนตร์และรอบฉายที่กำลังจะมาถึง</h2>
  <span class="text-secondary small">แสดงเฉพาะรอบที่ยังไม่เริ่มฉาย</span>
</div>

<?php if ($dbError !== null): ?>
  <div class="alert alert-danger"><?= e($dbError) ?></div>
<?php elseif (empty($movies)): ?>
  <div class="sf-card p-5 text-center text-secondary">
    ยังไม่มีภาพยนตร์ในระบบขณะนี้
  </div>
<?php else: ?>
  <div class="row g-4">
    <?php foreach ($movies as $movie): ?>
      <div class="col-md-6 col-lg-4">
        <div class="sf-card sf-movie-card h-100 d-flex flex-column overflow-hidden">
          <div class="sf-poster-wrap">
            <img
              src="<?= e(poster_src($movie['poster_url'])) ?>"
              alt="<?= e($movie['title']) ?>"
              class="sf-poster-img"
              loading="lazy"
            >
          </div>
          <div class="p-3 p-md-4 d-flex flex-column flex-grow-1">
            <h3 class="h5 fw-bold mb-1"><?= e($movie['title']) ?></h3>
            <div class="text-secondary small mb-3">ความยาว <?= (int) $movie['duration_min'] ?> นาที</div>

            <div class="mb-3 flex-grow-1">
              <div class="small text-secondary mb-2">รอบฉายที่เปิดจอง:</div>
              <?php if (empty($movie['showtimes'])): ?>
                <div class="small text-secondary fst-italic">ยังไม่มีรอบฉายที่เปิดจอง</div>
              <?php else: ?>
                <div class="d-flex flex-wrap gap-2">
                  <?php foreach (array_slice($movie['showtimes'], 0, 4) as $st): ?>
                    <a
                      href="<?= e(base_url('seats.php?showtime_id=' . (int) $st['id'])) ?>"
                      class="btn btn-sm sf-showtime-pill"
                      title="<?= e($st['hall_name']) ?> | Standard ฿<?= number_format((float) $st['price_standard'], 0) ?> / VIP ฿<?= number_format((float) $st['price_vip'], 0) ?>"
                    >
                      <span class="fw-semibold"><?= e(format_time($st['starts_at'])) ?></span>
                      <span class="sf-pill-sub"><?= e(format_thai_date($st['starts_at'])) ?></span>
                    </a>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <a
              href="<?= e(base_url('showtimes.php?movie_id=' . (int) $movie['id'])) ?>"
              class="btn btn-outline-warning btn-sm w-100 mt-auto"
            >
              ดูรอบฉายทั้งหมด (<?= count($movie['showtimes']) ?> รอบ)
            </a>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../views/footer.php'; ?>
