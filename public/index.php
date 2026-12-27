<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$pageTitle = 'หน้าแรก | SiamFilm';
$currentUser = Auth::user();

require __DIR__ . '/../views/header.php';
?>

<section class="sf-hero p-4 p-md-5 mb-4">
  <div class="row align-items-center g-4">
    <div class="col-lg-8">
      <span class="badge text-bg-warning mb-2">SiamFilm Cinema</span>
      <h1 class="display-6 fw-bold mb-3">จองตั๋วภาพยนตร์ออนไลน์ สะดวก รวดเร็ว ไม่ต้องรอคิว</h1>
      <p class="text-secondary mb-4">
        เลือกภาพยนตร์ รอบฉาย และที่นั่งที่คุณต้องการได้ทันที พร้อมระบบล็อกที่นั่ง 5 นาที และตั๋ว QR Code สำหรับเข้าชม
      </p>
      <?php if ($currentUser === null): ?>
        <div class="d-flex flex-wrap gap-2">
          <a href="<?= e(base_url('register.php')) ?>" class="btn btn-sf-gold px-4">สมัครสมาชิก</a>
          <a href="<?= e(base_url('login.php')) ?>" class="btn btn-outline-light px-4">เข้าสู่ระบบ</a>
        </div>
      <?php else: ?>
        <div class="alert alert-dark border-secondary d-inline-flex align-items-center gap-2 mb-0">
          <span>ยินดีต้อนรับคุณ <strong><?= e($currentUser['name']) ?></strong></span>
          <span class="badge bg-warning text-dark"><?= e($currentUser['role']) ?></span>
        </div>
      <?php endif; ?>
    </div>
    <div class="col-lg-4 text-lg-end">
      <div class="sf-card p-4 text-start">
        <h2 class="h6 text-warning mb-3">สถานะระบบ (Step 1)</h2>
        <ul class="list-unstyled small text-secondary mb-0 d-grid gap-2">
          <li>&#10003; สมัครสมาชิก / เข้าสู่ระบบ / ออกจากระบบ</li>
          <li>&#10003; แยกสิทธิ์ customer / staff / admin</li>
          <li>&#10003; ป้องกัน CSRF ทุกคำขอ POST</li>
          <li class="text-light-emphasis">&bull; รายการหนังและรอบฉาย (กำลังดำเนินการใน Step 2)</li>
        </ul>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../views/footer.php'; ?>
