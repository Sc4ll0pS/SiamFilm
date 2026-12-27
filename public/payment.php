<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireLogin();

$bookingId = (int) ($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);
if ($bookingId <= 0) {
    redirect('my_tickets.php');
}

$user = Auth::user();
$paymentError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $outcome = (string) ($_POST['outcome'] ?? '');
    $payResult = BookingService::processSimulatedPayment($bookingId, (int) $user['id'], $outcome);

    if ($payResult['ok']) {
        Flash::set('success', 'ชำระเงินจำลองสำเร็จ! ออกตั๋ว QR เรียบร้อยแล้ว');
        redirect('ticket.php?id=' . $bookingId);
    }

    if ($payResult['http_code'] === 403) {
        http_response_code(403);
        $pageTitle = '403 - ไม่มีสิทธิ์เข้าถึง | SiamFilm';
        $errorMessage = 'คุณไม่มีสิทธิ์ทำรายการชำระเงินของการจองนี้';
        require __DIR__ . '/../views/error_403.php';
        exit;
    }

    if ($payResult['http_code'] !== 200) {
        http_response_code($payResult['http_code']);
    }
    $paymentError = $payResult['error'] ?? 'ไม่สามารถดำเนินการชำระเงินได้';
}

$lookup = BookingService::getBookingForUser($bookingId, (int) $user['id']);

if ($lookup['status'] === 'not_found') {
    http_response_code(404);
    $pageTitle = 'ไม่พบรายการจอง | SiamFilm';
    require __DIR__ . '/../views/header.php';
    echo '<div class="sf-card p-5 text-center"><h1 class="h4 mb-3">ไม่พบรายการจอง</h1><a href="' . e(base_url('index.php')) . '" class="btn btn-sf-gold">กลับหน้าแรก</a></div>';
    require __DIR__ . '/../views/footer.php';
    exit;
}

if ($lookup['status'] === 'forbidden') {
    http_response_code(403);
    $pageTitle = '403 - ไม่มีสิทธิ์เข้าถึง | SiamFilm';
    $errorMessage = 'คุณไม่มีสิทธิ์เข้าถึงรายการจองของผู้อื่น';
    require __DIR__ . '/../views/error_403.php';
    exit;
}

$booking = $lookup['booking'];
$seats = $lookup['seats'];
$isPending = ($booking['status'] === 'pending' && $booking['remaining_seconds'] > 0);

$pageTitle = 'ชำระเงินจำลอง #' . $booking['id'] . ' | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="alert alert-info border-info mb-4" role="alert">
      <strong>โหมดชำระเงินจำลอง (Demo Payment)</strong> — ระบบนี้เป็นการจำลองการชำระเงินเพื่อการศึกษา ไม่มีการเก็บข้อมูลบัตรเครดิตหรือข้อมูลการเงินจริง
    </div>

    <?php if ($paymentError !== null): ?>
      <div class="alert alert-danger" role="alert"><?= e($paymentError) ?></div>
    <?php endif; ?>

    <div class="sf-card p-4 p-md-5">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
          <div class="small text-secondary">หมายเลขการจอง #<?= (int) $booking['id'] ?></div>
          <h1 class="h4 fw-bold mb-1"><?= e($booking['movie_title']) ?></h1>
          <div class="text-secondary small">
            <?= e($booking['hall_name']) ?> &bull;
            วันที่ <?= e(format_thai_date($booking['starts_at'])) ?>
            เวลา <?= e(format_time($booking['starts_at'])) ?> - <?= e(format_time($booking['ends_at'])) ?> น.
          </div>
        </div>

        <?php if ($isPending): ?>
          <div class="sf-timer-box text-center px-3 py-2">
            <div class="small text-secondary">เวลาที่เหลือในการชำระ</div>
            <div
              id="countdownTimer"
              class="fs-4 fw-bold text-warning"
              data-remaining-seconds="<?= (int) $booking['remaining_seconds'] ?>"
            >--:--</div>
          </div>
        <?php elseif ($booking['status'] === 'paid'): ?>
          <span class="badge text-bg-success fs-6 px-3 py-2">ชำระเงินแล้ว</span>
        <?php else: ?>
          <span class="badge text-bg-danger fs-6 px-3 py-2">หมดเวลาแล้ว</span>
        <?php endif; ?>
      </div>

      <hr class="border-secondary opacity-25">

      <!-- Seat & Server-Calculated Price Summary -->
      <div class="mb-4">
        <h2 class="h6 text-secondary mb-3">รายละเอียดที่นั่งและยอดชำระ (คำนวณโดยเซิร์ฟเวอร์)</h2>
        <?php if (empty($seats)): ?>
          <p class="text-secondary small mb-0">ที่นั่งถูกปล่อยกลับคืนสู่ระบบแล้ว</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-dark table-sm align-middle mb-0">
              <thead>
                <tr class="text-secondary">
                  <th>ที่นั่ง</th>
                  <th>ประเภท</th>
                  <th class="text-end">ราคา</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($seats as $seat): ?>
                  <tr>
                    <td class="fw-semibold"><?= e($seat['row_label'] . $seat['seat_no']) ?></td>
                    <td>
                      <span class="badge <?= $seat['seat_type'] === 'vip' ? 'text-bg-warning' : 'bg-secondary' ?>">
                        <?= $seat['seat_type'] === 'vip' ? 'VIP' : 'Standard' ?>
                      </span>
                    </td>
                    <td class="text-end">฿<?= number_format((float) $seat['price'], 2) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <tr>
                  <th colspan="2" class="pt-3">ยอดชำระรวมทั้งหมด</th>
                  <th class="text-end text-warning fs-5 pt-3">฿<?= number_format((float) $booking['total'], 2) ?></th>
                </tr>
              </tfoot>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div id="expiredNotice" class="alert alert-danger d-none" role="alert">
        หมดเวลาการล็อกที่นั่ง 5 นาทีแล้ว กรุณาเลือกที่นั่งและทำการจองใหม่อีกครั้ง
      </div>

      <?php if ($isPending): ?>
        <form method="post" action="<?= e(base_url('payment.php?booking_id=' . (int) $booking['id'])) ?>" id="demoPaymentForm">
          <?= Csrf::input() ?>
          <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">

          <div class="row g-3">
            <div class="col-sm-6">
              <button type="submit" name="outcome" value="success" class="btn btn-success w-100 py-2 fw-semibold js-pay-btn">
                จำลองชำระเงินสำเร็จ
              </button>
            </div>
            <div class="col-sm-6">
              <button type="submit" name="outcome" value="fail" class="btn btn-outline-danger w-100 py-2 fw-semibold js-pay-btn">
                จำลองชำระเงินไม่สำเร็จ
              </button>
            </div>
          </div>
        </form>
      <?php elseif ($booking['status'] === 'paid'): ?>
        <div class="d-flex gap-2 flex-wrap">
          <a href="<?= e(base_url('ticket.php?id=' . (int) $booking['id'])) ?>" class="btn btn-sf-gold">ดูตั๋ว QR Code</a>
          <a href="<?= e(base_url('my_tickets.php')) ?>" class="btn btn-outline-light">ตั๋วของฉันทั้งหมด</a>
        </div>
      <?php else: ?>
        <div class="d-flex gap-2 flex-wrap">
          <a href="<?= e(base_url('seats.php?showtime_id=' . (int) $booking['showtime_id'])) ?>" class="btn btn-sf-gold">กลับไปเลือกที่นั่งใหม่</a>
          <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline-light">กลับหน้าแรก</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($isPending): ?>
  <script src="<?= e(base_url('assets/js/countdown.js')) ?>"></script>
<?php endif; ?>

<?php require __DIR__ . '/../views/footer.php'; ?>
