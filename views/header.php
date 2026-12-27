<?php
$pageTitle = $pageTitle ?? 'SiamFilm - ระบบจองตั๋วภาพยนตร์ออนไลน์';
$currentUser = Auth::user();
$flashes = Flash::getAll();
$currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
?>
<!doctype html>
<html lang="th" data-bs-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= e(base_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100">

<nav class="navbar navbar-expand-lg navbar-dark sf-navbar sticky-top">
  <div class="container">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="<?= e(base_url('index.php')) ?>">
      <span class="sf-logo-badge">SF</span>
      <span class="sf-brand-text">SiamFilm</span>
    </a>

    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sfNavbar" aria-controls="sfNavbar" aria-expanded="false" aria-label="สลับเมนู">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="sfNavbar">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item">
          <a class="nav-link <?= str_ends_with($currentScript, '/index.php') && !str_contains($currentScript, '/admin/') ? 'active text-warning' : '' ?>" href="<?= e(base_url('index.php')) ?>">หน้าแรก</a>
        </li>
        <?php if ($currentUser !== null): ?>
          <li class="nav-item">
            <a class="nav-link <?= str_ends_with($currentScript, '/my_tickets.php') || str_ends_with($currentScript, '/ticket.php') ? 'active text-warning' : '' ?>" href="<?= e(base_url('my_tickets.php')) ?>">ตั๋วของฉัน</a>
          </li>
        <?php endif; ?>
        <?php if (Auth::hasRole(['staff', 'admin'])): ?>
          <li class="nav-item">
            <a class="nav-link <?= str_ends_with($currentScript, '/scan.php') ? 'active text-warning' : '' ?>" href="<?= e(base_url('scan.php')) ?>">สแกนตั๋ว</a>
          </li>
        <?php endif; ?>
        <?php if (Auth::hasRole('admin')): ?>
          <li class="nav-item">
            <a class="nav-link <?= str_contains($currentScript, '/admin/') ? 'active text-warning fw-semibold' : '' ?>" href="<?= e(base_url('admin/index.php')) ?>">จัดการระบบ (Admin)</a>
          </li>
        <?php endif; ?>
      </ul>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <?php if ($currentUser !== null): ?>
          <span class="text-secondary small me-1">
            <?= e($currentUser['name']) ?>
            <span class="badge bg-secondary ms-1"><?= e($currentUser['role']) ?></span>
          </span>
          <form method="post" action="<?= e(base_url('logout.php')) ?>" class="d-inline m-0">
            <?= Csrf::input() ?>
            <button type="submit" class="btn btn-outline-light btn-sm">ออกจากระบบ</button>
          </form>
        <?php else: ?>
          <a href="<?= e(base_url('login.php')) ?>" class="btn btn-outline-light btn-sm">เข้าสู่ระบบ</a>
          <a href="<?= e(base_url('register.php')) ?>" class="btn btn-sf-gold btn-sm">สมัครสมาชิก</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<main class="container py-4 flex-grow-1">
  <?php foreach ($flashes as $flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
      <?= e($flash['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="ปิด"></button>
    </div>
  <?php endforeach; ?>
