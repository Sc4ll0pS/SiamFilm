<?php

use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Lang;
use App\Core\SessionAuth;

$activeLang = Lang::current();
$pageTitle = $pageTitle ?? t('home.title');
$currentUser = SessionAuth::user();
$flashes = Flash::getAll();
$route = (string) ($GLOBALS['SIAMFILM_ROUTE'] ?? '');
?>
<!doctype html>
<html lang="<?= e($activeLang) ?>" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('sf_theme');
        var theme = saved || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        document.documentElement.setAttribute('data-bs-theme', theme);
      } catch (e) {}
    })();
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= e(base_url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100">

<nav class="navbar navbar-expand-lg sf-navbar sticky-top py-2">
  <div class="container">
    <a class="sf-brand me-4" href="<?= e(lang_url('')) ?>"><?= e(t('brand.name')) ?></a>

    <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#sfNavbar" aria-controls="sfNavbar" aria-expanded="false" aria-label="<?= e(t('nav.toggle')) ?>">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="sfNavbar">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-lg-2">
        <li class="nav-item">
          <a class="nav-link sf-nav-link <?= ($route === '' || $route === 'index.php') ? 'active' : '' ?>" href="<?= e(lang_url('')) ?>"><?= e(t('nav.home')) ?></a>
        </li>
        <?php if ($currentUser !== null): ?>
          <li class="nav-item">
            <a class="nav-link sf-nav-link <?= in_array($route, ['my-tickets', 'my_tickets', 'my_tickets.php', 'ticket', 'ticket.php'], true) ? 'active' : '' ?>" href="<?= e(lang_url('my-tickets')) ?>"><?= e(t('nav.my_tickets')) ?></a>
          </li>
        <?php endif; ?>
        <?php if (SessionAuth::hasRole(['staff', 'admin'])): ?>
          <li class="nav-item">
            <a class="nav-link sf-nav-link <?= in_array($route, ['scan', 'scan.php'], true) ? 'active' : '' ?>" href="<?= e(lang_url('scan')) ?>"><?= e(t('nav.scan')) ?></a>
          </li>
        <?php endif; ?>
        <?php if (SessionAuth::hasRole('admin')): ?>
          <li class="nav-item">
            <a class="nav-link sf-nav-link <?= str_starts_with($route, 'admin') ? 'active' : '' ?>" href="<?= e(lang_url('admin')) ?>"><?= e(t('nav.admin')) ?></a>
          </li>
        <?php endif; ?>
        <li class="nav-item">
          <a class="nav-link sf-nav-link <?= in_array($route, ['support', 'support.php'], true) ? 'active' : '' ?>" href="<?= e(lang_url('support')) ?>"><?= e(t('nav.support')) ?></a>
        </li>
      </ul>

      <div class="d-flex align-items-center gap-2 flex-wrap pt-2 pt-lg-0">
        <div class="sf-lang-switch" role="group" aria-label="Language">
          <a href="<?= e(switch_lang_url('th')) ?>" class="<?= $activeLang === 'th' ? 'active' : '' ?>">TH</a>
          <a href="<?= e(switch_lang_url('en')) ?>" class="<?= $activeLang === 'en' ? 'active' : '' ?>">EN</a>
        </div>

        <button
          type="button"
          id="btnThemeToggle"
          class="sf-theme-btn me-1"
          aria-label="<?= e(t('nav.theme_toggle')) ?>"
          title="<?= e(t('nav.theme_toggle')) ?>"
        >
          <svg class="sf-icon-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path>
          </svg>
          <svg class="sf-icon-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="5"></circle>
            <line x1="12" y1="1" x2="12" y2="3"></line>
            <line x1="12" y1="21" x2="12" y2="23"></line>
            <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
            <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
            <line x1="1" y1="12" x2="3" y2="12"></line>
            <line x1="21" y1="12" x2="23" y2="12"></line>
            <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
            <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
          </svg>
        </button>

        <?php if ($currentUser !== null): ?>
          <span class="small text-secondary me-1">
            <?= e($currentUser['name']) ?>
          </span>
          <form method="post" action="<?= e(lang_url('logout')) ?>" class="d-inline m-0">
            <?= Csrf::input() ?>
            <button type="submit" class="btn btn-sf-secondary btn-sm"><?= e(t('nav.logout')) ?></button>
          </form>
        <?php else: ?>
          <a href="<?= e(lang_url('login')) ?>" class="btn btn-sf-secondary btn-sm"><?= e(t('nav.login')) ?></a>
          <a href="<?= e(lang_url('register')) ?>" class="btn btn-sf-primary btn-sm"><?= e(t('nav.register')) ?></a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<main class="container py-4 py-md-5 flex-grow-1 sf-main">
  <?php foreach ($flashes as $flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show rounded-4 border-0 shadow-sm mb-4" role="alert">
      <?= e($flash['message']) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endforeach; ?>
