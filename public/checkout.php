<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireLogin();

$bookingId = (int) ($_GET['booking_id'] ?? $_POST['booking_id'] ?? 0);
if ($bookingId <= 0) {
    redirect('my-tickets');
}

$user = Auth::user();
$agreeError = null;
$couponError = null;
$couponInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $action = (string) ($_POST['action'] ?? 'agree');

    if ($action === 'apply_coupon' || $action === 'remove_coupon') {
        $couponInput = $action === 'remove_coupon' ? '' : (string) ($_POST['coupon_code'] ?? '');
        $cRes = BookingService::applyCoupon($bookingId, (int) $user['id'], $couponInput);

        if ($cRes['ok']) {
            Flash::set('success', $cRes['message'] ?? '');
            redirect('checkout?booking_id=' . $bookingId);
        }

        if ($cRes['http_code'] === 403) {
            http_response_code(403);
            $pageTitle = t('error.forbidden_title');
            $errorMessage = t('payment.err_forbidden');
            require __DIR__ . '/../views/error_403.php';
            exit;
        }

        http_response_code($cRes['http_code']);
        $couponError = $cRes['error'] ?? t('checkout.coupon_invalid');
    } else {
        $agreed = (($_POST['agree_no_refund'] ?? '') === '1');
        $res = BookingService::confirmCheckoutAgreement($bookingId, (int) $user['id'], $agreed);

        if ($res['ok']) {
            redirect('payment?booking_id=' . $bookingId);
        }

        if ($res['http_code'] === 403) {
            http_response_code(403);
            $pageTitle = t('error.forbidden_title');
            $errorMessage = t('payment.err_forbidden');
            require __DIR__ . '/../views/error_403.php';
            exit;
        }

        http_response_code($res['http_code']);
        $agreeError = $res['error'] ?? t('checkout.err_required');
    }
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
$seatLabels = array_map(
    fn ($s) => ($s['seat_type'] === 'sofa' ? 'SF' . (int) $s['seat_no'] : $s['row_label'] . $s['seat_no']),
    $seats
);
$isPending = ($booking['status'] === 'pending' && $booking['remaining_seconds'] > 0);
$hasDiscount = !empty($booking['coupon_code']) && (float) $booking['discount_amount'] > 0;

if ($booking['status'] === 'paid') {
    redirect('ticket?id=' . $bookingId);
}

$pageTitle = t('checkout.title', ['id' => $booking['id']]);
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7">
    <div class="sf-surface p-4 p-md-5">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
          <div class="small text-secondary"><?= e(t('checkout.booking_no', ['id' => (int) $booking['id']])) ?></div>
          <h1 class="h4 fw-semibold mb-0"><?= e(t('checkout.heading')) ?></h1>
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
        <?php else: ?>
          <span class="badge text-bg-danger px-3 py-2 rounded-pill"><?= e(t('checkout.expired_badge')) ?></span>
        <?php endif; ?>
      </div>

      <?php if ($agreeError !== null): ?>
        <div class="alert alert-danger rounded-3 py-2 small" role="alert"><?= e($agreeError) ?></div>
      <?php endif; ?>

      <!-- Booking Summary -->
      <div class="sf-surface-subtle p-4 mb-4">
        <div class="row g-3 small">
          <div class="col-sm-6">
            <div class="text-secondary"><?= e(t('checkout.movie')) ?></div>
            <div class="fw-semibold"><?= e($booking['movie_title']) ?></div>
          </div>
          <div class="col-sm-6">
            <div class="text-secondary"><?= e(t('checkout.hall')) ?></div>
            <div class="fw-semibold"><?= render_hall_name($booking['hall_name']) ?></div>
          </div>
          <div class="col-sm-6">
            <div class="text-secondary"><?= e(t('checkout.datetime')) ?></div>
            <div class="fw-semibold">
              <?= e(format_thai_date($booking['starts_at'])) ?> &middot;
              <?= e(format_time($booking['starts_at'])) ?> – <?= e(format_time($booking['ends_at'])) ?> <?= e(t('common.time_unit')) ?>
            </div>
          </div>
          <div class="col-sm-6">
            <div class="text-secondary"><?= e(t('checkout.seats')) ?></div>
            <div class="fw-semibold"><?= e(!empty($seatLabels) ? implode(', ', $seatLabels) : '-') ?></div>
          </div>

          <div class="col-12 pt-2 border-top d-grid gap-1">
            <?php if ($hasDiscount): ?>
              <div class="d-flex justify-content-between text-secondary">
                <span><?= e(t('checkout.subtotal')) ?></span>
                <span>฿<?= number_format((float) $booking['subtotal'], 2) ?></span>
              </div>
              <div class="d-flex justify-content-between text-success fw-medium">
                <span><?= e(t('checkout.discount', ['code' => $booking['coupon_code']])) ?></span>
                <span>-฿<?= number_format((float) $booking['discount_amount'], 2) ?></span>
              </div>
            <?php endif; ?>
            <div class="d-flex justify-content-between align-items-center pt-1">
              <span class="text-secondary"><?= e(t('checkout.total')) ?></span>
              <span class="fs-5 fw-semibold">฿<?= number_format((float) $booking['total'], 2) ?></span>
            </div>
          </div>
        </div>
      </div>

      <!-- Coupon Code Box -->
      <?php if ($isPending): ?>
        <div class="sf-surface-subtle p-3 mb-4">
          <label for="couponCodeInput" class="form-label small text-secondary mb-2">
            <?= e(t('checkout.coupon_label')) ?>
          </label>
          <?php if ($couponError !== null): ?>
            <div class="alert alert-danger rounded-3 py-2 small mb-2" role="alert"><?= e($couponError) ?></div>
          <?php endif; ?>

          <form method="post" action="<?= e(lang_url('checkout') . '?booking_id=' . (int) $booking['id']) ?>" class="d-flex gap-2 flex-wrap">
            <?= Csrf::input() ?>
            <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
            <input
              type="text"
              class="form-control flex-grow-1 font-monospace text-uppercase"
              style="min-width: 180px;"
              id="couponCodeInput"
              name="coupon_code"
              value="<?= e($couponInput !== '' ? $couponInput : (string) ($booking['coupon_code'] ?? '')) ?>"
              placeholder="<?= e(t('checkout.coupon_ph')) ?>"
              maxlength="50"
            >
            <button type="submit" name="action" value="apply_coupon" class="btn btn-sf-secondary btn-sm px-3 js-pay-btn">
              <?= e(t('checkout.coupon_apply')) ?>
            </button>
            <?php if ($hasDiscount): ?>
              <button type="submit" name="action" value="remove_coupon" class="btn btn-sf-danger-outline btn-sm px-3 js-pay-btn">
                <?= e(t('checkout.coupon_remove')) ?>
              </button>
            <?php endif; ?>
          </form>
        </div>
      <?php endif; ?>

      <div id="expiredNotice" class="alert alert-danger rounded-3 small d-none" role="alert">
        <?= e(t('checkout.expired_notice')) ?>
      </div>

      <?php if ($isPending): ?>
        <form method="post" action="<?= e(lang_url('checkout') . '?booking_id=' . (int) $booking['id']) ?>">
          <?= Csrf::input() ?>
          <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
          <input type="hidden" name="action" value="agree">

          <div class="p-3 rounded-3 border mb-4">
            <div class="form-check">
              <input
                class="form-check-input"
                type="checkbox"
                value="1"
                id="agreeNoRefund"
                name="agree_no_refund"
                required
              >
              <label class="form-check-label small fw-medium" for="agreeNoRefund">
                <?= e(t('checkout.checkbox')) ?>
              </label>
            </div>
            <div class="small text-secondary mt-2">
              <?= e(t('checkout.policy_note')) ?>
            </div>
          </div>

          <button type="submit" class="btn btn-sf-primary w-100 py-2 js-pay-btn">
            <?= e(t('checkout.continue')) ?>
          </button>
        </form>
      <?php else: ?>
        <div class="d-flex gap-2 flex-wrap">
          <a href="<?= e(lang_url('seats') . '?showtime_id=' . (int) $booking['showtime_id']) ?>" class="btn btn-sf-primary">
            <?= e(t('book.back_seats')) ?>
          </a>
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
