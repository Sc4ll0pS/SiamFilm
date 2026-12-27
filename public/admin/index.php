<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

// Only admin role can access this page (returns HTTP 403 for customer/staff - AC-03)
Auth::requireRole('admin');

$movieError = null;
$showtimeError = null;

// Preserve form values on error
$movieTitle = '';
$durationMin = '120';
$posterUrl = '';

$selectedMovieId = '';
$selectedHallId = '';
$defaultTs = strtotime('+2 hours');
$startDateInput = date('Y-m-d', $defaultTs);
$startHourInput = date('H', $defaultTs);
$startMinuteInput = date('i', $defaultTs);
$priceStandard = '180';
$priceVip = '280';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_movie') {
        $movieTitle = (string) ($_POST['title'] ?? '');
        $durationMin = (string) ($_POST['duration_min'] ?? '');
        $posterUrl = (string) ($_POST['poster_url'] ?? '');

        $res = AdminService::addMovie($movieTitle, (int) $durationMin, $posterUrl);
        if ($res['ok']) {
            Flash::set('success', 'เพิ่มภาพยนตร์ "' . trim($movieTitle) . '" เรียบร้อยแล้ว');
            redirect('admin/index.php');
        }
        http_response_code(400);
        $movieError = $res['error'];
    } elseif ($action === 'add_showtime') {
        $selectedMovieId = (string) ($_POST['movie_id'] ?? '');
        $selectedHallId = (string) ($_POST['hall_id'] ?? '');
        $priceStandard = (string) ($_POST['price_standard'] ?? '');
        $priceVip = (string) ($_POST['price_vip'] ?? '');

        if (!empty($_POST['starts_at'])) {
            $startsAtInput = (string) $_POST['starts_at'];
            $parsedTs = strtotime(str_replace('T', ' ', $startsAtInput));
            if ($parsedTs !== false) {
                $startDateInput = date('Y-m-d', $parsedTs);
                $startHourInput = date('H', $parsedTs);
                $startMinuteInput = date('i', $parsedTs);
            }
        } else {
            $startDateInput = trim((string) ($_POST['start_date'] ?? ''));
            $startHourInput = str_pad(trim((string) ($_POST['start_hour'] ?? '00')), 2, '0', STR_PAD_LEFT);
            $startMinuteInput = str_pad(trim((string) ($_POST['start_minute'] ?? '00')), 2, '0', STR_PAD_LEFT);
            $startsAtInput = "{$startDateInput} {$startHourInput}:{$startMinuteInput}:00";
        }

        $res = AdminService::addShowtime(
            (int) $selectedMovieId,
            (int) $selectedHallId,
            $startsAtInput,
            (float) $priceStandard,
            (float) $priceVip
        );
        if ($res['ok']) {
            Flash::set('success', 'เพิ่มรอบฉายใหม่เรียบร้อยแล้ว');
            redirect('admin/index.php');
        }
        http_response_code($res['http_code']);
        $showtimeError = $res['error'];
    }
}

$movies = AdminService::getAllMovies();
$halls = AdminService::getAllHalls();
$showtimes = AdminService::getRecentShowtimes();

$pageTitle = 'จัดการระบบ (Admin) | SiamFilm';
require __DIR__ . '/../../views/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <span class="badge text-bg-warning mb-1">Admin Panel</span>
    <h1 class="h4 fw-bold mb-0">จัดการภาพยนตร์และรอบฉาย</h1>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= e(base_url('scan.php')) ?>" class="btn btn-outline-warning btn-sm">ไปหน้าสแกนตั๋ว</a>
    <a href="<?= e(base_url('index.php')) ?>" class="btn btn-outline-light btn-sm">ดูหน้าเว็บไซต์</a>
  </div>
</div>

<div class="row g-4 mb-4">
  <!-- Add Movie Form -->
  <div class="col-lg-5">
    <div class="sf-card p-4 h-100">
      <h2 class="h5 fw-bold mb-3">เพิ่มภาพยนตร์ใหม่</h2>

      <?php if ($movieError !== null): ?>
        <div class="alert alert-danger py-2 small" role="alert"><?= e($movieError) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('admin/index.php')) ?>">
        <?= Csrf::input() ?>
        <input type="hidden" name="action" value="add_movie">

        <div class="mb-3">
          <label for="movieTitle" class="form-label">ชื่อภาพยนตร์</label>
          <input type="text" class="form-control" id="movieTitle" name="title" value="<?= e($movieTitle) ?>" maxlength="200" required>
        </div>

        <div class="mb-3">
          <label for="durationMin" class="form-label">ความยาว (นาที)</label>
          <input type="number" class="form-control" id="durationMin" name="duration_min" value="<?= e($durationMin) ?>" min="1" max="600" required>
        </div>

        <div class="mb-4">
          <label for="posterUrl" class="form-label">ลิงก์รูปโปสเตอร์ (ไม่บังคับ)</label>
          <input type="text" class="form-control" id="posterUrl" name="poster_url" value="<?= e($posterUrl) ?>" placeholder="https://... หรือเว้นว่างเพื่อใช้ภาพเริ่มต้น" maxlength="500">
        </div>

        <button type="submit" class="btn btn-sf-gold w-100">บันทึกภาพยนตร์</button>
      </form>
    </div>
  </div>

  <!-- Add Showtime Form -->
  <div class="col-lg-7">
    <div class="sf-card p-4 h-100">
      <h2 class="h5 fw-bold mb-1">เพิ่มรอบฉายใหม่</h2>
      <p class="text-secondary small mb-3">ระบบคำนวณเวลาจบอัตโนมัติจากความยาวหนัง และตรวจสอบรอบฉายเวลาชนกันในโรงเดียวกัน</p>

      <?php if ($showtimeError !== null): ?>
        <div class="alert alert-danger py-2 small" role="alert"><?= e($showtimeError) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('admin/index.php')) ?>">
        <?= Csrf::input() ?>
        <input type="hidden" name="action" value="add_showtime">

        <div class="row g-3">
          <div class="col-md-6">
            <label for="movieId" class="form-label">ภาพยนตร์</label>
            <select class="form-select" id="movieId" name="movie_id" required>
              <option value="">-- เลือกภาพยนตร์ --</option>
              <?php foreach ($movies as $m): ?>
                <option value="<?= (int) $m['id'] ?>" <?= ((string) $m['id'] === $selectedMovieId) ? 'selected' : '' ?>>
                  <?= e($m['title']) ?> (<?= (int) $m['duration_min'] ?> นาที)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-md-6">
            <label for="hallId" class="form-label">โรงภาพยนตร์</label>
            <select class="form-select" id="hallId" name="hall_id" required>
              <option value="">-- เลือกโรงภาพยนตร์ --</option>
              <?php foreach ($halls as $h): ?>
                <option value="<?= (int) $h['id'] ?>" <?= ((string) $h['id'] === $selectedHallId) ? 'selected' : '' ?>>
                  <?= e($h['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-md-6">
            <label for="startDate" class="form-label">วันที่ฉาย</label>
            <input type="date" class="form-control" id="startDate" name="start_date" value="<?= e($startDateInput) ?>" required>
          </div>

          <div class="col-6 col-md-3">
            <label for="startHour" class="form-label">ชั่วโมง (24 ชม.)</label>
            <select class="form-select" id="startHour" name="start_hour" required>
              <?php for ($h = 0; $h <= 23; $h++): ?>
                <?php $hh = str_pad((string) $h, 2, '0', STR_PAD_LEFT); ?>
                <option value="<?= $hh ?>" <?= ($hh === $startHourInput) ? 'selected' : '' ?>><?= $hh ?> น.</option>
              <?php endfor; ?>
            </select>
          </div>

          <div class="col-6 col-md-3">
            <label for="startMinute" class="form-label">นาที</label>
            <select class="form-select" id="startMinute" name="start_minute" required>
              <?php for ($m = 0; $m <= 59; $m++): ?>
                <?php $mm = str_pad((string) $m, 2, '0', STR_PAD_LEFT); ?>
                <option value="<?= $mm ?>" <?= ($mm === $startMinuteInput) ? 'selected' : '' ?>><?= $mm ?></option>
              <?php endfor; ?>
            </select>
          </div>

          <div class="col-sm-6">
            <label for="priceStandard" class="form-label">ราคา Standard (บาท)</label>
            <input type="number" step="0.01" min="1" class="form-control" id="priceStandard" name="price_standard" value="<?= e($priceStandard) ?>" required>
          </div>

          <div class="col-sm-6">
            <label for="priceVip" class="form-label">ราคา VIP (บาท)</label>
            <input type="number" step="0.01" min="1" class="form-control" id="priceVip" name="price_vip" value="<?= e($priceVip) ?>" required>
          </div>
        </div>

        <button type="submit" class="btn btn-sf-gold w-100 mt-4">บันทึกรอบฉาย</button>
      </form>
    </div>
  </div>
</div>

<!-- Existing Showtimes Table -->
<div class="sf-card p-4">
  <h2 class="h5 fw-bold mb-3">รายการรอบฉายล่าสุด</h2>
  <?php if (empty($showtimes)): ?>
    <p class="text-secondary mb-0">ยังไม่มีรอบฉายในระบบ</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-dark table-hover align-middle mb-0 small">
        <thead>
          <tr class="text-secondary">
            <th>#</th>
            <th>ภาพยนตร์</th>
            <th>โรง</th>
            <th>วันและเวลา</th>
            <th class="text-end">Standard</th>
            <th class="text-end">VIP</th>
            <th>สถานะ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($showtimes as $st): ?>
            <tr>
              <td><?= (int) $st['id'] ?></td>
              <td class="fw-semibold"><?= e($st['movie_title']) ?></td>
              <td><?= e($st['hall_name']) ?></td>
              <td>
                <?= e(format_thai_date($st['starts_at'])) ?>
                <?= e(format_time($st['starts_at'])) ?> - <?= e(format_time($st['ends_at'])) ?> น.
              </td>
              <td class="text-end">฿<?= number_format((float) $st['price_standard'], 0) ?></td>
              <td class="text-end text-warning">฿<?= number_format((float) $st['price_vip'], 0) ?></td>
              <td>
                <?php if ((bool) $st['is_started']): ?>
                  <span class="badge bg-secondary">เริ่มแล้ว</span>
                <?php else: ?>
                  <span class="badge text-bg-success">เปิดจอง</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../views/footer.php'; ?>
