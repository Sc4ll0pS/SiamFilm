<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireLogin();

$bookingId = (int) ($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);
if ($bookingId <= 0) {
    redirect('my-tickets');
}

$user = Auth::user();
$paymentError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $outcome = (string) ($_POST['outcome'] ?? '');
    $payResult = BookingService::processSimulatedPayment($bookingId, (int) $user['id'], $outcome);

    if ($payResult['ok']) {
        Flash::set('success', t('payment.success_flash'));
        redirect('ticket?id=' . $bookingId);
    }

    if ($payResult['http_code'] === 403) {
        http_response_code(403);
        $pageTitle = t('error.forbidden_title');
        $errorMessage = t('payment.err_forbidden');
        require __DIR__ . '/../views/error_403.php';
        exit;
    }

    if ($payResult['http_code'] !== 200) {
        http_response_code($payResult['http_code']);
    }
    $paymentError = $payResult['error'] ?? t('payment.err_invalid');
}

$lookup = BookingService::getBookingForUser($bookingId, (int) $user['id']);

if ($lookup['status'] === 'not_found') {
    http_response_code(404);
    $pageTitle = '404 | SiamFilm';
    require __DIR__ . '/../views/header.php';
    echo '<div class="sf-surface p-5 text-center mx-auto" style="max-width:480px;"><h1 class="h4 fw-semibold mb-3">' . e(t('payment.err_not_found')) . '</h1><a href="' . e(lang_url('')) . '" class="btn btn-sf-primary">' . e(t('common.back_home')) . '</a></div>';
    require __DIR__ . '/../views/footer.php';
    exit;
}

if ($lookup['status'] === 'forbidden') {
    http_response_code(403);
    $pageTitle = t('error.forbidden_title');
    $errorMessage = t('payment.err_forbidden');
    require __DIR__ . '/../views/error_403.php';
    exit;
}

$booking = $lookup['booking'];
$seats = $lookup['seats'];
$isPending = ($booking['status'] === 'pending' && $booking['remaining_seconds'] > 0);

// Require checkout agreement before accessing payment page for pending bookings (FR-14)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $isPending && $booking['checkout_agreed_at'] === null) {
    Flash::set('warning', t('payment.err_need_agree'));
    redirect('checkout?booking_id=' . $bookingId);
}

$pageTitle = t('payment.title', ['id' => $booking['id']]);
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="sf-surface-subtle p-3 mb-4 small d-flex align-items-center gap-2">
      <span class="badge text-bg-dark rounded-pill"><?= e(t('payment.demo_badge')) ?></span>
      <span class="text-secondary"><?= e(t('payment.demo_notice')) ?></span>
    </div>

    <?php if ($paymentError !== null): ?>
      <div class="alert alert-danger rounded-3 py-2 small" role="alert"><?= e($paymentError) ?></div>
    <?php endif; ?>

    <div class="sf-surface p-4 p-md-5">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
          <div class="small text-secondary"><?= e(t('checkout.booking_no', ['id' => (int) $booking['id']])) ?></div>
          <h1 class="h4 fw-semibold mb-1"><?= e($booking['movie_title']) ?></h1>
          <div class="text-secondary small">
            <?= render_hall_name($booking['hall_name']) ?> &middot;
            <?= e(format_thai_date($booking['starts_at'])) ?> &middot;
            <?= e(format_time($booking['starts_at'])) ?> – <?= e(format_time($booking['ends_at'])) ?> <?= e(t('common.time_unit')) ?>
          </div>
        </div>

        <?php if ($isPending): ?>
          <div class="sf-timer-box text-center px-3 py-2">
            <div class="small text-secondary"><?= e(t('checkout.remaining')) ?></div>
            <div
              id="countdownTimer"
              class="fs-4 fw-semibold"
              data-remaining-seconds="<?= (int) $booking['remaining_seconds'] ?>"
            >--:--</div>
          </div>
        <?php elseif ($booking['status'] === 'paid'): ?>
          <span class="badge text-bg-success rounded-pill px-3 py-2"><?= e(t('payment.status_paid')) ?></span>
        <?php else: ?>
          <span class="badge text-bg-danger rounded-pill px-3 py-2"><?= e(t('checkout.expired_badge')) ?></span>
        <?php endif; ?>
      </div>

      <div class="mb-4">
        <?php if (empty($seats)): ?>
          <p class="text-secondary small mb-0"><?= e(t('payment.released_note')) ?></p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr class="text-secondary small">
                  <th><?= e(t('payment.col_seat')) ?></th>
                  <th><?= e(t('payment.col_type')) ?></th>
                  <th class="text-end"><?= e(t('payment.col_price')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($seats as $seat): ?>
                  <tr>
                    <td class="fw-medium">
                      <?= e($seat['seat_type'] === 'sofa' ? 'SF' . (int) $seat['seat_no'] : $seat['row_label'] . $seat['seat_no']) ?>
                    </td>
                    <td class="small text-secondary">
                      <?php
                        if ($seat['seat_type'] === 'sofa') {
                            echo e(t('common.sofa'));
                        } elseif ($seat['seat_type'] === 'vip') {
                            echo e(t('common.vip'));
                        } else {
                            echo e(t('common.standard'));
                        }
                      ?>
                    </td>
                    <td class="text-end">฿<?= number_format((float) $seat['price'], 2) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <?php if (!empty($booking['coupon_code']) && (float) $booking['discount_amount'] > 0): ?>
                  <tr class="text-secondary small">
                    <td colspan="2" class="pt-2"><?= e(t('checkout.subtotal')) ?></td>
                    <td class="text-end pt-2">฿<?= number_format((float) $booking['subtotal'], 2) ?></td>
                  </tr>
                  <tr class="text-success small">
                    <td colspan="2"><?= e(t('checkout.discount', ['code' => $booking['coupon_code']])) ?></td>
                    <td class="text-end">-฿<?= number_format((float) $booking['discount_amount'], 2) ?></td>
                  </tr>
                <?php endif; ?>
                <tr>
                  <th colspan="2" class="pt-3 small text-secondary fw-normal"><?= e(t('payment.total_label')) ?></th>
                  <th class="text-end fs-5 fw-semibold pt-3">฿<?= number_format((float) $booking['total'], 2) ?></th>
                </tr>
              </tfoot>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div id="expiredNotice" class="alert alert-danger rounded-3 small d-none" role="alert">
        <?= e(t('checkout.expired_notice')) ?>
      </div>

      <?php if ($isPending): ?>
        <form method="post" action="<?= e(lang_url('payment') . '?booking_id=' . (int) $booking['id']) ?>" id="demoPaymentForm">
          <?= Csrf::input() ?>
          <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">

          <div class="row g-3">
            <div class="col-sm-6">
              <button type="submit" name="outcome" value="success" class="btn btn-sf-primary w-100 py-2 js-pay-btn">
                <?= e(t('payment.btn_success')) ?>
              </button>
            </div>
            <div class="col-sm-6">
              <button type="submit" name="outcome" value="fail" class="btn btn-sf-danger-outline w-100 py-2 js-pay-btn">
                <?= e(t('payment.btn_fail')) ?>
              </button>
            </div>
          </div>
        </form>
      <?php elseif ($booking['status'] === 'paid'): ?>
        <div class="d-flex gap-2 flex-wrap">
          <a href="<?= e(lang_url('ticket') . '?id=' . (int) $booking['id']) ?>" class="btn btn-sf-primary"><?= e(t('payment.view_ticket')) ?></a>
          <a href="<?= e(lang_url('my-tickets')) ?>" class="btn btn-sf-secondary"><?= e(t('nav.my_tickets')) ?></a>
        </div>
      <?php else: ?>
        <div class="d-flex gap-2 flex-wrap">
          <a href="<?= e(lang_url('seats') . '?showtime_id=' . (int) $booking['showtime_id']) ?>" class="btn btn-sf-primary"><?= e(t('book.back_seats')) ?></a>
          <a href="<?= e(lang_url('')) ?>" class="btn btn-sf-secondary"><?= e(t('common.back_home')) ?></a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($isPending): ?>
  <script src="<?= e(base_url('assets/js/countdown.js')) ?>"></script>
<?php endif; ?>

<?php require __DIR__ . '/../views/footer.php'; ?>
