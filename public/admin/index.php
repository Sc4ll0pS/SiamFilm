<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

// Only admin role can access this page (returns HTTP 403 for customer/staff - AC-03)
Auth::requireRole('admin');

$pageTitle = 'จัดการระบบ (Admin) | SiamFilm';
require __DIR__ . '/../../views/header.php';
?>

<div class="sf-card p-4 p-md-5">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
      <span class="badge text-bg-warning mb-2">Admin Panel</span>
      <h1 class="h4 fw-bold mb-0">หน้าจัดการระบบ SiamFilm</h1>
    </div>
    <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline-light btn-sm">กลับหน้าแรก</a>
  </div>
  <p class="text-secondary mb-0">
    สิทธิ์ผู้ดูแลระบบได้รับการตรวจสอบแล้ว หน้าจัดการภาพยนตร์และรอบฉายจะเพิ่มใน Step 4
  </p>
</div>

<?php require __DIR__ . '/../../views/footer.php'; ?>
