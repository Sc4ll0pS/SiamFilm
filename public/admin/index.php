<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

// Only admin role can access this page (returns HTTP 403 for customer/staff - AC-03)
Auth::requireRole('admin');

$movieError = null;
$showtimeError = null;

// Edit mode state (GET ?edit_movie=ID or ?edit_showtime=ID)
$editMovieId = filter_input(INPUT_GET, 'edit_movie', FILTER_VALIDATE_INT) ?: 0;
$editShowtimeId = filter_input(INPUT_GET, 'edit_showtime', FILTER_VALIDATE_INT) ?: 0;

// Default Movie form values
$movieTitle = '';
$durationMin = '120';
$posterUrl = '';

// Default Showtime form values (24-hour format)
$selectedMovieId = '';
$selectedHallId = '';
$defaultTs = strtotime('+2 hours');
$startDateInput = date('Y-m-d', $defaultTs);
$startHourInput = date('H', $defaultTs);
$startMinuteInput = date('i', $defaultTs);
$priceStandard = '180';
$priceVip = '280';

// Pre-fill forms when opening in edit mode (GET)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($editMovieId > 0) {
        $editingMovie = AdminService::findMovie($editMovieId);
        if ($editingMovie) {
            $movieTitle = $editingMovie['title'];
            $durationMin = (string) $editingMovie['duration_min'];
            $posterUrl = (string) ($editingMovie['poster_url'] ?? '');
        } else {
            $editMovieId = 0;
            Flash::set('warning', 'ไม่พบภาพยนตร์ที่ต้องการแก้ไข');
        }
    }

    if ($editShowtimeId > 0) {
        $editingShowtime = AdminService::findShowtime($editShowtimeId);
        if ($editingShowtime) {
            $selectedMovieId = (string) $editingShowtime['movie_id'];
            $selectedHallId = (string) $editingShowtime['hall_id'];
            $stTs = strtotime($editingShowtime['starts_at']);
            if ($stTs !== false) {
                $startDateInput = date('Y-m-d', $stTs);
                $startHourInput = date('H', $stTs);
                $startMinuteInput = date('i', $stTs);
            }
            $priceStandard = (string) (float) $editingShowtime['price_standard'];
            $priceVip = (string) (float) $editingShowtime['price_vip'];
        } else {
            $editShowtimeId = 0;
            Flash::set('warning', 'ไม่พบรอบฉายที่ต้องการแก้ไข');
        }
    }
}

// Handle POST actions (all protected by CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::requireValid();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_movie' || $action === 'update_movie') {
        $movieTitle = (string) ($_POST['title'] ?? '');
        $durationMin = (string) ($_POST['duration_min'] ?? '');
        $posterUrl = (string) ($_POST['poster_url'] ?? '');

        if ($action === 'update_movie') {
            $editMovieId = (int) ($_POST['movie_id'] ?? 0);
            $res = AdminService::updateMovie($editMovieId, $movieTitle, (int) $durationMin, $posterUrl);
            if ($res['ok']) {
                Flash::set('success', 'แก้ไขข้อมูลภาพยนตร์ #' . $editMovieId . ' เรียบร้อยแล้ว');
                redirect('admin/index.php');
            }
            http_response_code($res['http_code']);
            $movieError = $res['error'];
        } else {
            $res = AdminService::addMovie($movieTitle, (int) $durationMin, $posterUrl);
            if ($res['ok']) {
                Flash::set('success', 'เพิ่มภาพยนตร์ "' . trim($movieTitle) . '" เรียบร้อยแล้ว');
                redirect('admin/index.php');
            }
            http_response_code(400);
            $movieError = $res['error'];
        }
    } elseif ($action === 'delete_movie') {
        $targetId = (int) ($_POST['movie_id'] ?? 0);
        $res = AdminService::deleteMovie($targetId);
        if ($res['ok']) {
            Flash::set('success', 'ลบภาพยนตร์ #' . $targetId . ' เรียบร้อยแล้ว');
            redirect('admin/index.php');
        }
        http_response_code($res['http_code']);
        Flash::set('danger', $res['error'] ?? 'ไม่สามารถลบภาพยนตร์ได้');
        redirect('admin/index.php');
    } elseif ($action === 'add_showtime' || $action === 'update_showtime') {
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

        if ($action === 'update_showtime') {
            $editShowtimeId = (int) ($_POST['showtime_id'] ?? 0);
            $res = AdminService::updateShowtime(
                $editShowtimeId,
                (int) $selectedMovieId,
                (int) $selectedHallId,
                $startsAtInput,
                (float) $priceStandard,
                (float) $priceVip
            );
            if ($res['ok']) {
                Flash::set('success', 'แก้ไขรอบฉาย #' . $editShowtimeId . ' เรียบร้อยแล้ว');
                redirect('admin/index.php');
            }
            http_response_code($res['http_code']);
            $showtimeError = $res['error'];
        } else {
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
    } elseif ($action === 'delete_showtime') {
        $targetId = (int) ($_POST['showtime_id'] ?? 0);
        $res = AdminService::deleteShowtime($targetId);
        if ($res['ok']) {
            Flash::set('success', 'ลบรอบฉาย #' . $targetId . ' เรียบร้อยแล้ว');
            redirect('admin/index.php');
        }
        http_response_code($res['http_code']);
        Flash::set('danger', $res['error'] ?? 'ไม่สามารถลบรอบฉายได้');
        redirect('admin/index.php');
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
  <!-- Add / Edit Movie Form -->
  <div class="col-lg-5" id="movieFormCard">
    <div class="sf-card p-4 h-100 <?= $editMovieId > 0 ? 'border-warning' : '' ?>">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-bold mb-0">
          <?= $editMovieId > 0 ? 'แก้ไขภาพยนตร์ #' . $editMovieId : 'เพิ่มภาพยนตร์ใหม่' ?>
        </h2>
        <?php if ($editMovieId > 0): ?>
          <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-outline-secondary btn-sm">ยกเลิก</a>
        <?php endif; ?>
      </div>

      <?php if ($movieError !== null): ?>
        <div class="alert alert-danger py-2 small" role="alert"><?= e($movieError) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('admin/index.php')) ?>">
        <?= Csrf::input() ?>
        <input type="hidden" name="action" value="<?= $editMovieId > 0 ? 'update_movie' : 'add_movie' ?>">
        <?php if ($editMovieId > 0): ?>
          <input type="hidden" name="movie_id" value="<?= $editMovieId ?>">
        <?php endif; ?>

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

        <button type="submit" class="btn btn-sf-gold w-100">
          <?= $editMovieId > 0 ? 'บันทึกการแก้ไขภาพยนตร์' : 'บันทึกภาพยนตร์' ?>
        </button>
      </form>
    </div>
  </div>

  <!-- Add / Edit Showtime Form -->
  <div class="col-lg-7" id="showtimeFormCard">
    <div class="sf-card p-4 h-100 <?= $editShowtimeId > 0 ? 'border-warning' : '' ?>">
      <div class="d-flex justify-content-between align-items-center mb-1">
        <h2 class="h5 fw-bold mb-0">
          <?= $editShowtimeId > 0 ? 'แก้ไขรอบฉาย #' . $editShowtimeId : 'เพิ่มรอบฉายใหม่' ?>
        </h2>
        <?php if ($editShowtimeId > 0): ?>
          <a href="<?= e(base_url('admin/index.php')) ?>" class="btn btn-outline-secondary btn-sm">ยกเลิก</a>
        <?php endif; ?>
      </div>
      <p class="text-secondary small mb-3">ระบบคำนวณเวลาจบอัตโนมัติจากความยาวหนัง และตรวจสอบรอบฉายเวลาชนกันในโรงเดียวกัน</p>

      <?php if ($showtimeError !== null): ?>
        <div class="alert alert-danger py-2 small" role="alert"><?= e($showtimeError) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(base_url('admin/index.php')) ?>">
        <?= Csrf::input() ?>
        <input type="hidden" name="action" value="<?= $editShowtimeId > 0 ? 'update_showtime' : 'add_showtime' ?>">
        <?php if ($editShowtimeId > 0): ?>
          <input type="hidden" name="showtime_id" value="<?= $editShowtimeId ?>">
        <?php endif; ?>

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

        <button type="submit" class="btn btn-sf-gold w-100 mt-4">
          <?= $editShowtimeId > 0 ? 'บันทึกการแก้ไขรอบฉาย' : 'บันทึกรอบฉาย' ?>
        </button>
      </form>
    </div>
  </div>
</div>

<!-- Movies Table -->
<div class="sf-card p-4 mb-4">
  <h2 class="h5 fw-bold mb-3">รายการภาพยนตร์ทั้งหมด (<?= count($movies) ?> เรื่อง)</h2>
  <?php if (empty($movies)): ?>
    <p class="text-secondary mb-0">ยังไม่มีภาพยนตร์ในระบบ</p>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table table-dark table-hover align-middle mb-0 small">
        <thead>
          <tr class="text-secondary">
            <th>#</th>
            <th>ภาพยนตร์</th>
            <th>ความยาว</th>
            <th>จำนวนรอบฉาย</th>
            <th class="text-end">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($movies as $m): ?>
            <tr>
              <td><?= (int) $m['id'] ?></td>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <img
                    src="<?= e(poster_src($m['poster_url'])) ?>"
                    alt=""
                    width="32"
                    height="48"
                    class="rounded object-fit-cover"
                  >
                  <span class="fw-semibold"><?= e($m['title']) ?></span>
                </div>
              </td>
              <td><?= (int) $m['duration_min'] ?> นาที</td>
              <td><?= (int) $m['showtime_count'] ?> รอบ</td>
              <td class="text-end text-nowrap">
                <a
                  href="<?= e(base_url('admin/index.php?edit_movie=' . (int) $m['id'] . '#movieFormCard')) ?>"
                  class="btn btn-outline-warning btn-sm"
                >แก้ไข</a>
                <form
                  method="post"
                  action="<?= e(base_url('admin/index.php')) ?>"
                  class="d-inline"
                  onsubmit="return confirm('ยืนยันการลบภาพยนตร์เรื่องนี้?');"
                >
                  <?= Csrf::input() ?>
                  <input type="hidden" name="action" value="delete_movie">
                  <input type="hidden" name="movie_id" value="<?= (int) $m['id'] ?>">
                  <button
                    type="submit"
                    class="btn btn-outline-danger btn-sm"
                    <?= (int) $m['showtime_count'] > 0 ? 'title="ต้องลบรอบฉายของภาพยนตร์นี้ก่อน"' : '' ?>
                  >ลบ</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- Showtimes Table -->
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
            <th class="text-end">จัดการ</th>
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
                <?php if ((int) $st['booking_count'] > 0): ?>
                  <span class="badge bg-info text-dark ms-1"><?= (int) $st['booking_count'] ?> การจอง</span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <a
                  href="<?= e(base_url('admin/index.php?edit_showtime=' . (int) $st['id'] . '#showtimeFormCard')) ?>"
                  class="btn btn-outline-warning btn-sm"
                >แก้ไข</a>
                <form
                  method="post"
                  action="<?= e(base_url('admin/index.php')) ?>"
                  class="d-inline"
                  onsubmit="return confirm('ยืนยันการลบรอบฉายนี้?');"
                >
                  <?= Csrf::input() ?>
                  <input type="hidden" name="action" value="delete_showtime">
                  <input type="hidden" name="showtime_id" value="<?= (int) $st['id'] ?>">
                  <button
                    type="submit"
                    class="btn btn-outline-danger btn-sm"
                    <?= (int) $st['booking_count'] > 0 ? 'title="รอบนี้มีการจองแล้ว"' : '' ?>
                  >ลบ</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../../views/footer.php'; ?>
