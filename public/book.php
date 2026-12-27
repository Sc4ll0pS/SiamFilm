<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}

Csrf::requireValid();

$showtimeId = filter_input(INPUT_POST, 'showtime_id', FILTER_VALIDATE_INT) ?: 0;
$rawSeatIds = $_POST['seat_ids'] ?? [];
if (!is_array($rawSeatIds)) {
    $rawSeatIds = [];
}

$user = Auth::user();
$result = BookingService::createBooking((int) $user['id'], (int) $showtimeId, $rawSeatIds);

if ($result['ok']) {
    Flash::set('success', 'ล็อกที่นั่งเรียบร้อยแล้ว กรุณาชำระเงินภายใน 5 นาที');
    redirect('payment.php?booking_id=' . (int) $result['booking_id']);
}

http_response_code($result['http_code']);
$pageTitle = 'ไม่สามารถจองที่นั่งได้ | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center py-4">
  <div class="col-md-7 col-lg-6">
    <div class="sf-card p-4 p-md-5 text-center">
      <div class="display-5 text-warning mb-2">!</div>
      <h1 class="h4 fw-bold mb-3">ไม่สามารถจองที่นั่งได้</h1>
      <p class="text-secondary mb-4"><?= e($result['error'] ?? 'เกิดข้อผิดพลาดในการจอง') ?></p>
      <div class="d-flex justify-content-center gap-2 flex-wrap">
        <?php if ($showtimeId > 0): ?>
          <a href="<?= e(base_url('seats.php?showtime_id=' . (int) $showtimeId)) ?>" class="btn btn-sf-gold">
            กลับไปเลือกที่นั่งใหม่
          </a>
        <?php endif; ?>
        <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline-light">กลับหน้าแรก</a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../views/footer.php'; ?>
