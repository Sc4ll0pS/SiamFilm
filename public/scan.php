<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

Auth::requireRole(['staff', 'admin']);

$pageTitle = t('scan.title');
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-7">
    <h1 class="sf-section-title mb-4"><?= e(t('scan.heading')) ?></h1>

    <div id="scanResultBox" class="sf-surface p-4 mb-4 d-none" role="status" aria-live="polite"></div>

    <div class="sf-surface p-4 mb-4">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h2 class="h6 fw-semibold mb-0"><?= e(t('scan.camera_heading')) ?></h2>
        <div class="d-flex gap-2">
          <button type="button" id="btnStartCamera" class="btn btn-sf-primary btn-sm"><?= e(t('scan.start_camera')) ?></button>
          <button type="button" id="btnStopCamera" class="btn btn-sf-secondary btn-sm d-none"><?= e(t('scan.stop_camera')) ?></button>
        </div>
      </div>
      <div id="qrReader" class="sf-qr-reader rounded-4 overflow-hidden"></div>
      <div
        id="cameraStatus"
        class="small text-secondary mt-2"
        data-active-text="<?= e(t('scan.camera_active')) ?>"
        data-stopped-text="<?= e(t('scan.camera_stopped')) ?>"
        data-error-text="<?= e(t('scan.camera_error')) ?>"
      >
        <?= e(t('scan.camera_hint')) ?>
      </div>
    </div>

    <div class="sf-surface p-4">
      <h2 class="h6 fw-semibold mb-3"><?= e(t('scan.manual_heading')) ?></h2>
      <form
        id="manualScanForm"
        data-api-url="<?= e(lang_url('api/scan')) ?>"
        data-csrf-token="<?= e(Csrf::token()) ?>"
        data-valid-title="<?= e(t('scan.valid_title')) ?>"
        data-used-title="<?= e(t('scan.used_title')) ?>"
        data-invalid-title="<?= e(t('scan.invalid_title')) ?>"
        data-network-err="<?= e(t('scan.err_network')) ?>"
        data-lbl-movie="<?= e(t('checkout.movie')) ?>"
        data-lbl-hall="<?= e(t('checkout.hall')) ?>"
        data-lbl-seats="<?= e(t('checkout.seats')) ?>"
        data-lbl-customer="<?= e(t('scan.customer')) ?>"
        data-lbl-showtime="<?= e(t('scan.showtime')) ?>"
        data-lbl-code="<?= e(t('ticket.code_label')) ?>"
      >
        <div class="d-flex gap-2">
          <input
            type="text"
            class="form-control font-monospace"
            id="ticketCodeInput"
            name="ticket_code"
            placeholder="<?= e(t('scan.manual_ph')) ?>"
            autocomplete="off"
            required
          >
          <button type="submit" class="btn btn-sf-primary px-4 text-nowrap" id="btnVerifyManual">
            <?= e(t('scan.verify_btn')) ?>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?= e(base_url('assets/js/scanner.js')) ?>"></script>

<?php require __DIR__ . '/../views/footer.php'; ?>
