<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

if (Auth::check()) {
    redirect('index.php');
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

    if ($password !== $confirmPassword) {
        $error = 'รหัสผ่านและยืนยันรหัสผ่านไม่ตรงกัน';
    } else {
        try {
            $result = Auth::register($name, $email, $password);
            if ($result['ok']) {
                Flash::set('success', 'สมัครสมาชิกเรียบร้อยแล้ว กรุณาเข้าสู่ระบบ');
                redirect('login.php');
            }
            $error = $result['error'];
        } catch (Throwable $e) {
            $error = 'เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล กรุณาลองใหม่อีกครั้ง';
        }
    }
}

$pageTitle = 'สมัครสมาชิก | SiamFilm';
require __DIR__ . '/../views/header.php';
?>

<div class="row justify-content-center">
  <div class="col-md-6 col-lg-5">
    <div class="sf-card p-4 p-md-5">
      <h1 class="h4 fw-bold mb-1">สมัครสมาชิก</h1>
      <p class="text-secondary small mb-4">สร้างบัญชี SiamFilm เพื่อจองตั๋วภาพยนตร์ออนไลน์</p>

      <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('register.php')) ?>" novalidate>
        <?= Csrf::input() ?>

        <div class="mb-3">
          <label for="name" class="form-label">ชื่อ-นามสกุล</label>
          <input type="text" class="form-control" id="name" name="name" value="<?= e($name) ?>" maxlength="100" required>
        </div>

        <div class="mb-3">
          <label for="email" class="form-label">อีเมล</label>
          <input type="email" class="form-control" id="email" name="email" value="<?= e($email) ?>" maxlength="150" required>
        </div>

        <div class="mb-3">
          <label for="password" class="form-label">รหัสผ่าน</label>
          <input type="password" class="form-control" id="password" name="password" minlength="6" required>
          <div class="form-text">อย่างน้อย 6 ตัวอักษร</div>
        </div>

        <div class="mb-4">
          <label for="confirm_password" class="form-label">ยืนยันรหัสผ่าน</label>
          <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="6" required>
        </div>

        <button type="submit" class="btn btn-sf-gold w-100 py-2">สมัครสมาชิก</button>
      </form>

      <div class="text-center mt-4 small text-secondary">
        มีบัญชีอยู่แล้ว? <a href="<?= e(base_url('login.php')) ?>" class="text-warning text-decoration-none">เข้าสู่ระบบ</a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../views/footer.php'; ?>
