<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$faqs = t_list('support.faqs');
$pageTitle = t('support.title');
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-lg-8">
    <h1 class="sf-section-title mb-4"><?= e(t('support.heading')) ?></h1>

    <!-- Contact Card -->
    <div class="sf-surface p-4 mb-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
      <div>
        <div class="small text-secondary"><?= e(t('support.contact_label')) ?></div>
        <div class="fw-semibold fs-5">
          <a href="mailto:contact@siamfilm.com" class="sf-link">contact@siamfilm.com</a>
        </div>
      </div>
      <a href="mailto:contact@siamfilm.com" class="btn btn-sf-primary btn-sm">
        <?= e(t('support.contact_heading')) ?>
      </a>
    </div>

    <!-- FAQ -->
    <h2 class="h5 fw-semibold mb-3"><?= e(t('support.faq_heading')) ?></h2>
    <div class="accordion sf-accordion" id="faqAccordion">
      <?php foreach ($faqs as $idx => $item): ?>
        <div class="accordion-item">
          <h3 class="accordion-header" id="faqHead<?= $idx ?>">
            <button
              class="accordion-button <?= $idx === 0 ? '' : 'collapsed' ?>"
              type="button"
              data-bs-toggle="collapse"
              data-bs-target="#faqBody<?= $idx ?>"
              aria-expanded="<?= $idx === 0 ? 'true' : 'false' ?>"
              aria-controls="faqBody<?= $idx ?>"
            >
              <?= e($item['q']) ?>
            </button>
          </h3>
          <div
            id="faqBody<?= $idx ?>"
            class="accordion-collapse collapse <?= $idx === 0 ? 'show' : '' ?>"
            aria-labelledby="faqHead<?= $idx ?>"
            data-bs-parent="#faqAccordion"
          >
            <div class="accordion-body text-secondary small">
              <?= e($item['a']) ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../views/footer.php'; ?>
