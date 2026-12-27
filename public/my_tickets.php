<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireLogin();

$user = Auth::user();
$bookings = BookingService::getUserBookings((int) $user['id']);

$pageTitle = 'ตั๋วของฉัน | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h1 class="h4 fw-bold mb-1">ตั๋วของฉันและประวัติการจอง</h1>
    <div class="text-secondary small">รายการจองทั้งหมดของบัญชี <?= e($user['name']) ?></div>
  </div>
  <a href="<?= e(base_url('index.php')) ?>" class="btn btn-sf-gold btn-sm">จองตั๋วเพิ่ม</a>
</div>

<?php if (empty($bookings)): ?>
  <div class="sf-card p-5 text-center">
    <p class="text-secondary mb-3">คุณยังไม่มีประวัติการจองตั๋ว</p>
    <a href="<?= e(base_url('index.php')) ?>" class="btn btn-sf-gold">เลือกดูภาพยนตร์</a>
  </div>
<?php else: ?>
  <div class="d-grid gap-3">
    <?php foreach ($bookings as $b): ?>
      <div class="sf-card p-3 p-md-4">
        <div class="row align-items-center g-3">
          <div class="col-md-7">
            <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
              <span class="small text-secondary">#<?= (int) $b['id'] ?></span>
              <?php if ($b['status'] === 'paid'): ?>
                <span class="badge text-bg-success">ชำระแล้ว</span>
                <?php if ($b['used_at'] !== null): ?>
                  <span class="badge text-bg-secondary">ใช้ตั๋วแล้ว</span>
                <?php endif; ?>
              <?php elseif ($b['status'] === 'pending'): ?>
                <span class="badge text-bg-warning">รอชำระเงิน</span>
              <?php else: ?>
                <span class="badge text-bg-danger">หมดอายุ</span>
              <?php endif; ?>
            </div>
            <h2 class="h5 fw-bold mb-1"><?= e($b['movie_title']) ?></h2>
            <div class="small text-secondary">
              <?= e($b['hall_name']) ?> &bull;
              <?= e(format_thai_date($b['starts_at'])) ?> เวลา <?= e(format_time($b['starts_at'])) ?> น.
              <?php if (!empty($b['seat_labels'])): ?>
                &bull; ที่นั่ง <strong class="text-warning"><?= e($b['seat_labels']) ?></strong>
              <?php endif; ?>
            </div>
          </div>

          <div class="col-md-2 text-md-end">
            <div class="small text-secondary">ยอดรวม</div>
            <div class="fw-bold text-light">฿<?= number_format((float) $b['total'], 2) ?></div>
          </div>

          <div class="col-md-3 text-md-end">
            <?php if ($b['status'] === 'paid'): ?>
              <a href="<?= e(base_url('ticket.php?id=' . (int) $b['id'])) ?>" class="btn btn-sf-gold btn-sm w-100">
                ดูตั๋ว QR Code
              </a>
            <?php elseif ($b['status'] === 'pending'): ?>
              <a href="<?= e(base_url('payment.php?booking_id=' . (int) $b['id'])) ?>" class="btn btn-outline-warning btn-sm w-100">
                ดำเนินการชำระเงิน
              </a>
            <?php else: ?>
              <a href="<?= e(base_url('seats.php?showtime_id=' . (int) $b['showtime_id'])) ?>" class="btn btn-outline-secondary btn-sm w-100">
                จองรอบนี้อีกครั้ง
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../views/footer.php'; ?>
