<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireLogin();

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
if ($bookingId <= 0) {
    redirect('my_tickets.php');
}

$user = Auth::user();
$lookup = BookingService::getBookingForUser($bookingId, (int) $user['id']);

if ($lookup['status'] === 'not_found') {
    http_response_code(404);
    $pageTitle = 'ไม่พบตั๋ว | SiamFilm';
    require __DIR__ . '/../views/header.php';
    echo '<div class="sf-card p-5 text-center"><h1 class="h4 mb-3">ไม่พบรายการตั๋วที่ต้องการ</h1><a href="' . e(base_url('my_tickets.php')) . '" class="btn btn-sf-gold">ไปที่ตั๋วของฉัน</a></div>';
    require __DIR__ . '/../views/footer.php';
    exit;
}

// AC-14: Changing id to view another user's ticket returns HTTP 403
if ($lookup['status'] === 'forbidden') {
    http_response_code(403);
    $pageTitle = '403 - ไม่มีสิทธิ์ดูตั๋วนี้ | SiamFilm';
    $errorMessage = 'คุณไม่มีสิทธิ์ดูตั๋วของผู้อื่น';
    require __DIR__ . '/../views/error_403.php';
    exit;
}

$booking = $lookup['booking'];
$seats = $lookup['seats'];
$seatLabels = array_map(fn ($s) => $s['row_label'] . $s['seat_no'], $seats);

$pageTitle = 'ตั๋วภาพยนตร์ #' . $booking['id'] . ' | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="mb-3">
  <a href="<?= e(base_url('my_tickets.php')) ?>" class="text-warning text-decoration-none small">&larr; กลับไปที่ตั๋วของฉัน</a>
</div>

<div class="row justify-content-center">
  <div class="col-md-8 col-lg-6">
    <?php if ($booking['status'] !== 'paid'): ?>
      <div class="sf-card p-4 p-md-5 text-center">
        <h1 class="h4 fw-bold mb-2">ยังไม่มีตั๋ว QR Code</h1>
        <?php if ($booking['status'] === 'pending'): ?>
          <p class="text-secondary mb-4">รายการจองนี้ยังรอการชำระเงิน กรุณาชำระเงินก่อนหมดเวลา</p>
          <a href="<?= e(base_url('payment.php?booking_id=' . (int) $booking['id'])) ?>" class="btn btn-sf-gold">ไปหน้าชำระเงิน</a>
        <?php else: ?>
          <p class="text-secondary mb-4">รายการจองนี้หมดเวลาแล้ว</p>
          <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline-light">กลับหน้าแรก</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="sf-card sf-ticket-card overflow-hidden">
        <div class="p-4 border-bottom border-secondary border-opacity-25 d-flex justify-content-between align-items-center">
          <div>
            <span class="badge text-bg-warning">SiamFilm E-Ticket</span>
            <h1 class="h5 fw-bold mt-2 mb-0"><?= e($booking['movie_title']) ?></h1>
          </div>
          <?php if ($booking['used_at'] !== null): ?>
            <span class="badge text-bg-secondary">ใช้งานแล้ว</span>
          <?php else: ?>
            <span class="badge text-bg-success">พร้อมใช้งาน</span>
          <?php endif; ?>
        </div>

        <div class="p-4">
          <div class="row g-3 small mb-4">
            <div class="col-6">
              <div class="text-secondary">โรงภาพยนตร์</div>
              <div class="fw-semibold"><?= e($booking['hall_name']) ?></div>
            </div>
            <div class="col-6">
              <div class="text-secondary">วันที่ / เวลา</div>
              <div class="fw-semibold">
                <?= e(format_thai_date($booking['starts_at'])) ?>
                <?= e(format_time($booking['starts_at'])) ?> น.
              </div>
            </div>
            <div class="col-6">
              <div class="text-secondary">ที่นั่ง</div>
              <div class="fw-semibold text-warning"><?= e(implode(', ', $seatLabels)) ?></div>
            </div>
            <div class="col-6">
              <div class="text-secondary">ยอดชำระ</div>
              <div class="fw-semibold">฿<?= number_format((float) $booking['total'], 2) ?></div>
            </div>
            <?php if ($booking['used_at'] !== null): ?>
              <div class="col-12">
                <div class="alert alert-secondary py-2 px-3 mb-0 small">
                  ตรวจตั๋วเข้าชมแล้วเมื่อ: <?= e($booking['used_at']) ?>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <!-- QR Code -->
          <div class="text-center p-4 rounded-3 bg-white text-dark">
            <div id="ticketQrCode" class="d-inline-block" data-ticket-code="<?= e($booking['ticket_code']) ?>"></div>
            <div class="mt-3 small text-muted">รหัสตั๋ว (Ticket Code)</div>
            <div class="font-monospace fw-bold small text-break"><?= e($booking['ticket_code']) ?></div>
          </div>

          <div class="text-center text-secondary small mt-3">
            แสดง QR Code นี้ให้พนักงานสแกนที่หน้าโรงภาพยนตร์ (ใช้ได้ครั้งเดียว)
          </div>
        </div>
      </div>

      <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
      <script>
        (function () {
          const el = document.getElementById('ticketQrCode');
          if (!el || typeof QRCode === 'undefined') return;
          new QRCode(el, {
            text: el.dataset.ticketCode,
            width: 200,
            height: 200,
            colorDark: '#000000',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
          });
        })();
      </script>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../views/footer.php'; ?>
