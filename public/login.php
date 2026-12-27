<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

if (Auth::check()) {
    redirect('');
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();

    $email = (string) ($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    try {
        $result = Auth::login($email, $password);
        if ($result['ok']) {
            Flash::set('success', t('auth.login_success'));
            redirect('');
        }
        $error = $result['error'];
    } catch (Throwable $e) {
        $error = t('error.db');
    }
}

$pageTitle = t('auth.login_title');
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-6 col-lg-4">
    <div class="sf-surface p-4 p-md-5">
      <h1 class="h4 fw-semibold mb-4"><?= e(t('auth.login_heading')) ?></h1>

      <?php if ($error !== null): ?>
        <div class="alert alert-danger rounded-3 py-2 small" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(lang_url('login')) ?>" novalidate>
        <?= Csrf::input() ?>

        <div class="mb-3">
          <label for="email" class="form-label small text-secondary"><?= e(t('auth.email')) ?></label>
          <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required>
        </div>

        <div class="mb-4">
          <label for="password" class="form-label small text-secondary"><?= e(t('auth.password')) ?></label>
          <input type="password" class="form-control" id="password" name="password" required>
        </div>

        <button type="submit" class="btn btn-sf-primary w-100 py-2"><?= e(t('nav.login')) ?></button>
      </form>

      <div class="text-center mt-4 small text-secondary">
        <?= e(t('auth.no_account')) ?>
        <a href="<?= e(lang_url('register')) ?>" class="sf-link"><?= e(t('nav.register')) ?></a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../views/footer.php'; ?>
