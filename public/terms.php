<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$sections = t_list('terms.sections');
$pageTitle = t('terms.title');
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <div class="mb-4">
      <h1 class="sf-section-title mb-1"><?= e(t('terms.heading')) ?></h1>
      <div class="small text-secondary"><?= e(t('terms.updated')) ?></div>
    </div>

    <div class="sf-surface p-4 p-md-5 d-grid gap-4">
      <?php foreach ($sections as $sec): ?>
        <section>
          <h2 class="h6 fw-semibold mb-2"><?= e($sec['heading']) ?></h2>
          <p class="text-secondary mb-0"><?= e($sec['body']) ?></p>
        </section>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../views/footer.php'; ?>
