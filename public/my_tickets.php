<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireLogin();

$user = Auth::user();
$bookings = BookingService::getUserBookings((int) $user['id']);

$pageTitle = t('my_tickets.title');
require __DIR__ . '/../views/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <h1 class="sf-section-title mb-0"><?= e(t('my_tickets.heading')) ?></h1>
  <a href="<?= e(lang_url('')) ?>" class="btn btn-sf-primary btn-sm"><?= e(t('my_tickets.book_more')) ?></a>
</div>

<?php if (empty($bookings)): ?>
  <div class="sf-surface p-5 text-center">
    <p class="text-secondary mb-3"><?= e(t('my_tickets.empty')) ?></p>
    <a href="<?= e(lang_url('')) ?>" class="btn btn-sf-primary"><?= e(t('my_tickets.browse')) ?></a>
  </div>
<?php else: ?>
  <div class="d-grid gap-3">
    <?php foreach ($bookings as $b): ?>
      <div class="sf-surface p-4">
        <div class="row align-items-center g-3">
          <div class="col-md-7">
            <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
              <span class="small text-secondary">#<?= (int) $b['id'] ?></span>
              <?php if ($b['status'] === 'paid'): ?>
                <span class="badge text-bg-success rounded-pill"><?= e(t('my_tickets.status_paid')) ?></span>
                <?php if ($b['used_at'] !== null): ?>
                  <span class="badge text-bg-secondary rounded-pill"><?= e(t('ticket.status_used')) ?></span>
                <?php endif; ?>
              <?php elseif ($b['status'] === 'pending'): ?>
                <span class="badge text-bg-warning rounded-pill"><?= e(t('my_tickets.status_pend')) ?></span>
              <?php else: ?>
                <span class="badge text-bg-light text-secondary border rounded-pill"><?= e(t('my_tickets.status_exp')) ?></span>
              <?php endif; ?>
            </div>
            <h2 class="h5 fw-semibold mb-1"><?= e($b['movie_title']) ?></h2>
            <div class="small text-secondary">
              <?= render_hall_name($b['hall_name']) ?> &middot;
              <?= e(format_thai_date($b['starts_at'])) ?> <?= e(format_time($b['starts_at'])) ?> <?= e(t('common.time_unit')) ?>
              <?php if (!empty($b['seat_labels'])): ?>
                &middot; <strong class="text-body"><?= e($b['seat_labels']) ?></strong>
              <?php endif; ?>
            </div>
          </div>

          <div class="col-md-2 text-md-end">
            <div class="fw-semibold">฿<?= number_format((float) $b['total'], 2) ?></div>
          </div>

          <div class="col-md-3 text-md-end">
            <?php if ($b['status'] === 'paid'): ?>
              <a href="<?= e(lang_url('ticket') . '?id=' . (int) $b['id']) ?>" class="btn btn-sf-primary btn-sm w-100">
                <?= e(t('payment.view_ticket')) ?>
              </a>
            <?php elseif ($b['status'] === 'pending'): ?>
              <?php $nextRoute = $b['checkout_agreed_at'] === null ? 'checkout' : 'payment'; ?>
              <a href="<?= e(lang_url($nextRoute) . '?booking_id=' . (int) $b['id']) ?>" class="btn btn-sf-primary btn-sm w-100">
                <?= e($b['checkout_agreed_at'] === null ? t('ticket.go_checkout') : t('ticket.go_payment')) ?>
              </a>
            <?php else: ?>
              <a href="<?= e(lang_url('seats') . '?showtime_id=' . (int) $b['showtime_id']) ?>" class="btn btn-sf-secondary btn-sm w-100">
                <?= e(t('my_tickets.book_again')) ?>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../views/footer.php'; ?>
