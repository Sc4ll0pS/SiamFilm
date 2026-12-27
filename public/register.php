<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

if (Auth::check()) {
    redirect('');
}

$error = null;
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();

    $name = (string) ($_POST['name'] ?? '');
    $email = (string) ($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $termsAccepted = (($_POST['terms_accepted'] ?? '') === '1')
        && (($_POST['terms_scrolled'] ?? '') === '1');

    if ($password !== $confirmPassword) {
        http_response_code(400);
        $error = t('auth.err_password_match');
    } elseif (!$termsAccepted) {
        http_response_code(400);
        $error = t('auth.err_terms_required');
    } else {
        try {
            $result = Auth::register($name, $email, $password, true);
            if ($result['ok']) {
                Flash::set('success', t('auth.register_success'));
                redirect('login');
            }
            http_response_code(400);
            $error = $result['error'];
        } catch (Throwable $e) {
            http_response_code(500);
            $error = t('error.db');
        }
    }
}

$termsSections = t_list('terms.sections');
$pageTitle = t('auth.register_title');
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7 col-lg-5">
    <div class="sf-surface p-4 p-md-5">
      <h1 class="h4 fw-semibold mb-4"><?= e(t('auth.register_heading')) ?></h1>

      <?php if ($error !== null): ?>
        <div class="alert alert-danger rounded-3 py-2 small" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(lang_url('register')) ?>" id="registerForm" novalidate>
        <?= Csrf::input() ?>
        <input type="hidden" name="terms_scrolled" id="termsScrolledInput" value="0">

        <div class="mb-3">
          <label for="name" class="form-label small text-secondary"><?= e(t('auth.name')) ?></label>
          <input type="text" class="form-control" id="name" name="name" value="<?= e($name) ?>" maxlength="100" required>
        </div>

        <div class="mb-3">
          <label for="email" class="form-label small text-secondary"><?= e(t('auth.email')) ?></label>
          <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" maxlength="150" required>
        </div>

        <div class="mb-3">
          <label for="password" class="form-label small text-secondary"><?= e(t('auth.password')) ?></label>
          <input type="password" class="form-control" id="password" name="password" minlength="6" required>
          <div class="form-text small"><?= e(t('auth.password_hint')) ?></div>
        </div>

        <div class="mb-4">
          <label for="confirm_password" class="form-label small text-secondary"><?= e(t('auth.confirm_password')) ?></label>
          <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="6" required>
        </div>

        <!-- Terms of Service gate (open -> scroll to end -> tick accept) -->
        <div class="sf-surface-subtle p-3 mb-4">
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <button
              type="button"
              class="btn btn-sf-secondary btn-sm"
              data-bs-toggle="modal"
              data-bs-target="#termsModal"
              id="btnOpenTerms"
            >
              <?= e(t('auth.terms_open_btn')) ?>
            </button>
            <a href="<?= e(lang_url('terms')) ?>" target="_blank" rel="noopener" class="small sf-link">
              <?= e(t('auth.terms_page_link')) ?>
            </a>
          </div>

          <div
            id="termsStatusHint"
            class="small text-secondary mb-2"
            data-ok-text="<?= e(t('auth.terms_scrolled_ok')) ?>"
          >
            <?= e(t('auth.terms_scroll_hint')) ?>
          </div>

          <div class="form-check">
            <input
              class="form-check-input"
              type="checkbox"
              value="1"
              id="termsAccepted"
              name="terms_accepted"
              disabled
              required
            >
            <label class="form-check-label small" for="termsAccepted">
              <?= e(t('auth.terms_accept_label')) ?>
            </label>
          </div>
        </div>

        <button type="submit" id="btnRegisterSubmit" class="btn btn-sf-primary w-100 py-2" disabled>
          <?= e(t('nav.register')) ?>
        </button>
      </form>

      <div class="text-center mt-4 small text-secondary">
        <?= e(t('auth.have_account')) ?>
        <a href="<?= e(lang_url('login')) ?>" class="sf-link"><?= e(t('nav.login')) ?></a>
      </div>
    </div>
  </div>
</div>

<!-- Terms of Service Modal -->
<div class="modal fade" id="termsModal" tabindex="-1" aria-labelledby="termsModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-bottom">
        <div>
          <h2 class="modal-title h5 fw-semibold" id="termsModalLabel"><?= e(t('terms.heading')) ?></h2>
          <div class="small text-secondary"><?= e(t('terms.updated')) ?></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="termsScrollBox" class="sf-terms-scroll d-grid gap-3">
          <?php foreach ($termsSections as $sec): ?>
            <div>
              <h3 class="h6 fw-semibold mb-1"><?= e($sec['heading']) ?></h3>
              <p class="small text-secondary mb-0"><?= e($sec['body']) ?></p>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="modal-footer border-top justify-content-between">
        <span id="modalScrollStatus" class="small text-secondary" data-ok-text="<?= e(t('auth.terms_scrolled_ok')) ?>">
          <?= e(t('auth.terms_scroll_hint')) ?>
        </span>
        <button type="button" class="btn btn-sf-primary btn-sm" data-bs-dismiss="modal">
          <?= e(t('auth.terms_close')) ?>
        </button>
      </div>
    </div>
  </div>
</div>

<script src="<?= e(base_url('assets/js/terms_gate.js')) ?>"></script>

<?php require __DIR__ . '/../views/footer.php'; ?>
