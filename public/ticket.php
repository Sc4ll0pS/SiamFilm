<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireLogin();

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
if ($bookingId <= 0) {
    redirect('my-tickets');
}

$user = Auth::user();
$lookup = BookingService::getBookingForUser($bookingId, (int) $user['id']);

if ($lookup['status'] === 'not_found') {
    http_response_code(404);
    $pageTitle = '404 | SiamFilm';
    require __DIR__ . '/../views/header.php';
    echo '<div class="sf-surface p-5 text-center mx-auto" style="max-width:480px;"><h1 class="h4 fw-semibold mb-3">' . e(t('ticket.not_found')) . '</h1><a href="' . e(lang_url('my-tickets')) . '" class="btn btn-sf-primary">' . e(t('nav.my_tickets')) . '</a></div>';
    require __DIR__ . '/../views/footer.php';
    exit;
}

if ($lookup['status'] === 'forbidden') {
    http_response_code(403);
    $pageTitle = t('error.forbidden_title');
    $errorMessage = t('ticket.forbidden');
    require __DIR__ . '/../views/error_403.php';
    exit;
}

$booking = $lookup['booking'];
$seats = $lookup['seats'];
$seatLabels = array_map(
    fn ($s) => ($s['seat_type'] === 'sofa' ? 'SF' . (int) $s['seat_no'] : $s['row_label'] . $s['seat_no']),
    $seats
);

$pageTitle = t('ticket.title', ['id' => $booking['id']]);
require __DIR__ . '/../views/header.php';
?>

<div class="mb-4">
  <a href="<?= e(lang_url('my-tickets')) ?>" class="sf-link small">&larr; <?= e(t('ticket.back')) ?></a>
</div>

<div class="row justify-content-center">
  <div class="col-md-8 col-lg-5">
    <?php if ($booking['status'] !== 'paid'): ?>
      <div class="sf-surface p-5 text-center">
        <h1 class="h4 fw-semibold mb-2"><?= e(t('ticket.no_qr_title')) ?></h1>
        <?php if ($booking['status'] === 'pending'): ?>
          <p class="text-secondary small mb-4"><?= e(t('ticket.pending_note')) ?></p>
          <?php $nextRoute = $booking['checkout_agreed_at'] === null ? 'checkout' : 'payment'; ?>
          <a href="<?= e(lang_url($nextRoute) . '?booking_id=' . (int) $booking['id']) ?>" class="btn btn-sf-primary">
            <?= e($booking['checkout_agreed_at'] === null ? t('ticket.go_checkout') : t('ticket.go_payment')) ?>
          </a>
        <?php else: ?>
          <p class="text-secondary small mb-4"><?= e(t('ticket.expired_note')) ?></p>
          <a href="<?= e(lang_url('')) ?>" class="btn btn-sf-secondary"><?= e(t('common.back_home')) ?></a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="sf-surface overflow-hidden">
        <div class="p-4 border-bottom d-flex justify-content-between align-items-start gap-2">
          <div>
            <div class="small text-secondary mb-1"><?= e(t('ticket.badge')) ?></div>
            <h1 class="h5 fw-semibold mb-0"><?= e($booking['movie_title']) ?></h1>
          </div>
          <?php if ($booking['used_at'] !== null): ?>
            <span class="badge text-bg-secondary rounded-pill"><?= e(t('ticket.status_used')) ?></span>
          <?php else: ?>
            <span class="badge text-bg-success rounded-pill"><?= e(t('ticket.status_ready')) ?></span>
          <?php endif; ?>
        </div>

        <div class="p-4">
          <div class="row g-3 small mb-4">
            <div class="col-6">
              <div class="text-secondary"><?= e(t('checkout.hall')) ?></div>
              <div class="fw-semibold"><?= render_hall_name($booking['hall_name']) ?></div>
            </div>
            <div class="col-6">
              <div class="text-secondary"><?= e(t('checkout.datetime')) ?></div>
              <div class="fw-semibold">
                <?= e(format_thai_date($booking['starts_at'])) ?>
                <?= e(format_time($booking['starts_at'])) ?> <?= e(t('common.time_unit')) ?>
              </div>
            </div>
            <div class="col-6">
              <div class="text-secondary"><?= e(t('checkout.seats')) ?></div>
              <div class="fw-semibold"><?= e(implode(', ', $seatLabels)) ?></div>
            </div>
            <div class="col-6">
              <div class="text-secondary"><?= e(t('checkout.total')) ?></div>
              <div class="fw-semibold">฿<?= number_format((float) $booking['total'], 2) ?></div>
            </div>
            <?php if ($booking['used_at'] !== null): ?>
              <div class="col-12">
                <div class="sf-surface-subtle py-2 px-3 small text-secondary">
                  <?= e(t('ticket.used_at', ['time' => $booking['used_at']])) ?>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <div class="text-center p-4 sf-surface-subtle">
            <div id="ticketQrCode" class="d-inline-block bg-white p-2 rounded-3" data-ticket-code="<?= e($booking['ticket_code']) ?>"></div>
            <div class="mt-3 small text-secondary"><?= e(t('ticket.code_label')) ?></div>
            <div class="font-monospace fw-semibold small text-break"><?= e($booking['ticket_code']) ?></div>
          </div>

          <div class="text-center text-secondary small mt-3">
            <?= e(t('ticket.scan_hint')) ?>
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
            width: 196,
            height: 196,
            colorDark: '#1d1d1f',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
          });
        })();
      </script>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../views/footer.php'; ?>
