<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('');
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
    Flash::set('success', t('book.hold_success'));
    redirect('checkout?booking_id=' . (int) $result['booking_id']);
}

http_response_code($result['http_code']);
$pageTitle = t('book.error_title') . ' | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center py-4">
  <div class="col-md-6">
    <div class="sf-surface p-5 text-center">
      <h1 class="h4 fw-semibold mb-2"><?= e(t('book.error_title')) ?></h1>
      <p class="text-secondary mb-4"><?= e($result['error'] ?? '') ?></p>
      <div class="d-flex justify-content-center gap-2 flex-wrap">
        <?php if ($showtimeId > 0): ?>
          <a href="<?= e(lang_url('seats') . '?showtime_id=' . (int) $showtimeId) ?>" class="btn btn-sf-primary">
            <?= e(t('book.back_seats')) ?>
          </a>
        <?php endif; ?>
        <a href="<?= e(lang_url('')) ?>" class="btn btn-sf-secondary"><?= e(t('common.back_home')) ?></a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../views/footer.php'; ?>
