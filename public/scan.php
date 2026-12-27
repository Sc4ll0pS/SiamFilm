<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

// Staff or Admin only (customer receives HTTP 403)
Auth::requireRole(['staff', 'admin']);

$pageTitle = 'สแกนตรวจตั๋ว (Staff) | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
      <div>
        <span class="badge text-bg-info mb-1">Staff Scanner</span>
        <h1 class="h4 fw-bold mb-0">ตรวจตั๋วเข้าชมภาพยนตร์ (QR / รหัสตั๋ว)</h1>
      </div>
      <span class="text-secondary small">ตั๋ว 1 ใบใช้งานได้ครั้งเดียว</span>
    </div>

    <!-- Result Display Card -->
    <div id="scanResultBox" class="sf-card p-4 mb-4 d-none" role="status" aria-live="polite"></div>

    <!-- Camera QR Scanner -->
    <div class="sf-card p-4 mb-4">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h2 class="h6 fw-bold mb-0">สแกน QR Code ด้วยกล้อง</h2>
        <div class="d-flex gap-2">
          <button type="button" id="btnStartCamera" class="btn btn-sf-gold btn-sm">เปิดกล้องสแกน</button>
          <button type="button" id="btnStopCamera" class="btn btn-outline-secondary btn-sm d-none">ปิดกล้อง</button>
        </div>
      </div>
      <div id="qrReader" class="sf-qr-reader rounded-3 overflow-hidden"></div>
      <div id="cameraStatus" class="small text-secondary mt-2">
        หมายเหตุ: การเปิดกล้องบนมือถือต้องใช้งานผ่าน HTTPS (เช่น URL ของ Railway)
      </div>
    </div>

    <!-- Manual Ticket Code Input -->
    <div class="sf-card p-4">
      <h2 class="h6 fw-bold mb-3">กรอกรหัสตั๋วด้วยตนเอง</h2>
      <form
        id="manualScanForm"
        data-api-url="<?= e(base_url('api/scan.php')) ?>"
        data-csrf-token="<?= e(Csrf::token()) ?>"
      >
        <div class="input-group">
          <input
            type="text"
            class="form-control font-monospace"
            id="ticketCodeInput"
            name="ticket_code"
            placeholder="วางหรือพิมพ์รหัสตั๋ว 32 หลัก"
            autocomplete="off"
            required
          >
          <button type="submit" class="btn btn-sf-gold px-4" id="btnVerifyManual">ตรวจตั๋ว</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="<?= e(base_url('assets/js/scanner.js')) ?>"></script>

<?php require __DIR__ . '/../views/footer.php'; ?>
