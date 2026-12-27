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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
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
$seatLabels = array_map(fn ($s) => $s['row_label'] . $s['seat_no'], $seats);
$isPending = ($booking['status'] === 'pending' && $booking['remaining_seconds'] > 0);

// Already paid -> go view ticket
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

      <!-- Booking Summary next to agreement checkbox -->
      <div class="sf-surface-subtle p-4 mb-4">
        <div class="row g-3 small">
          <div class="col-sm-6">
            <div class="text-secondary"><?= e(t('checkout.movie')) ?></div>
            <div class="fw-semibold"><?= e($booking['movie_title']) ?></div>
          </div>
          <div class="col-sm-6">
            <div class="text-secondary"><?= e(t('checkout.hall')) ?></div>
            <div class="fw-semibold"><?= e($booking['hall_name']) ?></div>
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
          <div class="col-12 pt-2 border-top d-flex justify-content-between align-items-center">
            <span class="text-secondary"><?= e(t('checkout.total')) ?></span>
            <span class="fs-5 fw-semibold">฿<?= number_format((float) $booking['total'], 2) ?></span>
          </div>
        </div>
      </div>

      <div id="expiredNotice" class="alert alert-danger rounded-3 small d-none" role="alert">
        <?= e(t('checkout.expired_notice')) ?>
      </div>

      <?php if ($isPending): ?>
        <form method="post" action="<?= e(lang_url('checkout') . '?booking_id=' . (int) $booking['id']) ?>">
          <?= Csrf::input() ?>
          <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">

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
