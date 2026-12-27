<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

if (Auth::check()) {
    redirect('index.php');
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
            Flash::set('success', 'เข้าสู่ระบบสำเร็จ ยินดีต้อนรับสู่ SiamFilm');
            redirect('index.php');
        }
        $error = $result['error'];
    } catch (Throwable $e) {
        $error = 'เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล กรุณาลองใหม่อีกครั้ง';
    }
}

$pageTitle = 'เข้าสู่ระบบ | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <div class="sf-card p-4 p-md-5">
      <h1 class="h4 fw-bold mb-1">เข้าสู่ระบบ</h1>
      <p class="text-secondary small mb-4">เข้าสู่ระบบ SiamFilm ด้วยอีเมลและรหัสผ่านของคุณ</p>

      <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('login.php')) ?>" novalidate>
        <?= Csrf::input() ?>

        <div class="mb-3">
          <label for="email" class="form-label">อีเมล</label>
          <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" required>
        </div>

        <div class="mb-4">
          <label for="password" class="form-label">รหัสผ่าน</label>
          <input type="password" class="form-control" id="password" name="password" required>
        </div>

        <button type="submit" class="btn btn-sf-gold w-100 py-2">เข้าสู่ระบบ</button>
      </form>

      <div class="text-center mt-4 small text-secondary">
        ยังไม่มีบัญชี? <a href="<?= e(base_url('register.php')) ?>" class="text-warning text-decoration-none">สมัครสมาชิก</a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../views/footer.php'; ?>
