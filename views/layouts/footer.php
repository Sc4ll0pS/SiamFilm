</main>

<footer class="sf-footer py-4 mt-auto">
  <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 small text-secondary">
    <div>
      <span class="fw-semibold text-body"><?= e(t('brand.name')) ?></span>
      <span class="mx-2">&middot;</span>
      <span><?= e(t('common.timezone')) ?></span>
    </div>
    <div class="d-flex gap-3">
      <a href="<?= e(lang_url('support')) ?>" class="text-secondary text-decoration-none"><?= e(t('nav.support')) ?></a>
      <a href="<?= e(lang_url('terms')) ?>" class="text-secondary text-decoration-none"><?= e(t('nav.terms')) ?></a>
    </div>
  </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(base_url('assets/js/theme.js')) ?>"></script>
</body>
</html>
