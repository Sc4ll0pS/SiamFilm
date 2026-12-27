<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

Auth::requireRole('admin');

$movieError = null;
$showtimeError = null;

$editMovieId = filter_input(INPUT_GET, 'edit_movie', FILTER_VALIDATE_INT) ?: 0;
$editShowtimeId = filter_input(INPUT_GET, 'edit_showtime', FILTER_VALIDATE_INT) ?: 0;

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
$priceSofa = '600';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($editMovieId > 0) {
        $editingMovie = AdminService::findMovie($editMovieId);
        if ($editingMovie) {
            $movieTitle = $editingMovie['title'];
            $durationMin = (string) $editingMovie['duration_min'];
            $posterUrl = (string) ($editingMovie['poster_url'] ?? '');
        } else {
            $editMovieId = 0;
            Flash::set('warning', t('admin.err_movie_nf'));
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
            $priceSofa = (string) (float) ($editingShowtime['price_sofa'] ?? 0);
        } else {
            $editShowtimeId = 0;
            Flash::set('warning', t('admin.err_st_nf'));
        }
    }
}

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
                Flash::set('success', t('admin.flash_movie_upd', ['id' => $editMovieId]));
                redirect('admin');
            }
            http_response_code($res['http_code']);
            $movieError = $res['error'];
        } else {
            $res = AdminService::addMovie($movieTitle, (int) $durationMin, $posterUrl);
            if ($res['ok']) {
                Flash::set('success', t('admin.flash_movie_added'));
                redirect('admin');
            }
            http_response_code(400);
            $movieError = $res['error'];
        }
    } elseif ($action === 'delete_movie') {
        $targetId = (int) ($_POST['movie_id'] ?? 0);
        $res = AdminService::deleteMovie($targetId);
        if ($res['ok']) {
            Flash::set('success', t('admin.flash_movie_del', ['id' => $targetId]));
            redirect('admin');
        }
        http_response_code($res['http_code']);
        Flash::set('danger', $res['error'] ?? '');
        redirect('admin');
    } elseif ($action === 'add_showtime' || $action === 'update_showtime') {
        $selectedMovieId = (string) ($_POST['movie_id'] ?? '');
        $selectedHallId = (string) ($_POST['hall_id'] ?? '');
        $priceStandard = (string) ($_POST['price_standard'] ?? '');
        $priceVip = (string) ($_POST['price_vip'] ?? '');
        $priceSofa = (string) ($_POST['price_sofa'] ?? '0');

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
                (float) $priceVip,
                (float) $priceSofa
            );
            if ($res['ok']) {
                Flash::set('success', t('admin.flash_st_upd', ['id' => $editShowtimeId]));
                redirect('admin');
            }
            http_response_code($res['http_code']);
            $showtimeError = $res['error'];
        } else {
            $res = AdminService::addShowtime(
                (int) $selectedMovieId,
                (int) $selectedHallId,
                $startsAtInput,
                (float) $priceStandard,
                (float) $priceVip,
                (float) $priceSofa
            );
            if ($res['ok']) {
                Flash::set('success', t('admin.flash_st_added'));
                redirect('admin');
            }
            http_response_code($res['http_code']);
            $showtimeError = $res['error'];
        }
    } elseif ($action === 'delete_showtime') {
        $targetId = (int) ($_POST['showtime_id'] ?? 0);
        $res = AdminService::deleteShowtime($targetId);
        if ($res['ok']) {
            Flash::set('success', t('admin.flash_st_del', ['id' => $targetId]));
            redirect('admin');
        }
        http_response_code($res['http_code']);
        Flash::set('danger', $res['error'] ?? '');
        redirect('admin');
    }
}

$movies = AdminService::getAllMovies();
$halls = AdminService::getAllHalls();
$showtimes = AdminService::getRecentShowtimes();

$pageTitle = t('admin.title');
require __DIR__ . '/../../views/header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <h1 class="sf-section-title mb-0"><?= e(t('admin.heading')) ?></h1>
  <a href="<?= e(lang_url('scan')) ?>" class="btn btn-sf-secondary btn-sm"><?= e(t('nav.scan')) ?></a>
</div>

<div class="row g-4 mb-4">
  <!-- Add / Edit Movie -->
  <div class="col-lg-5" id="movieFormCard">
    <div class="sf-surface p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-semibold mb-0">
          <?= e($editMovieId > 0 ? t('admin.edit_movie', ['id' => $editMovieId]) : t('admin.add_movie')) ?>
        </h2>
        <?php if ($editMovieId > 0): ?>
          <a href="<?= e(lang_url('admin')) ?>" class="btn btn-sf-secondary btn-sm"><?= e(t('common.cancel')) ?></a>
        <?php endif; ?>
      </div>

      <?php if ($movieError !== null): ?>
        <div class="alert alert-danger rounded-3 py-2 small" role="alert"><?= e($movieError) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(lang_url('admin')) ?>">
        <?= Csrf::input() ?>
        <input type="hidden" name="action" value="<?= $editMovieId > 0 ? 'update_movie' : 'add_movie' ?>">
        <?php if ($editMovieId > 0): ?>
          <input type="hidden" name="movie_id" value="<?= $editMovieId ?>">
        <?php endif; ?>

        <div class="mb-3">
          <label for="movieTitle" class="form-label small text-secondary"><?= e(t('admin.movie_title')) ?></label>
          <input type="text" class="form-control" id="movieTitle" name="title" value="<?= e($movieTitle) ?>" maxlength="200" required>
        </div>

        <div class="mb-3">
          <label for="durationMin" class="form-label small text-secondary"><?= e(t('admin.duration')) ?></label>
          <input type="number" class="form-control" id="durationMin" name="duration_min" value="<?= e($durationMin) ?>" min="1" max="600" required>
        </div>

        <div class="mb-4">
          <label for="posterUrl" class="form-label small text-secondary"><?= e(t('admin.poster_url')) ?></label>
          <input type="text" class="form-control" id="posterUrl" name="poster_url" value="<?= e($posterUrl) ?>" placeholder="<?= e(t('admin.poster_ph')) ?>" maxlength="500">
        </div>

        <button type="submit" class="btn btn-sf-primary w-100">
          <?= e($editMovieId > 0 ? t('admin.update_movie') : t('admin.save_movie')) ?>
        </button>
      </form>
    </div>
  </div>

  <!-- Add / Edit Showtime -->
  <div class="col-lg-7" id="showtimeFormCard">
    <div class="sf-surface p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h5 fw-semibold mb-0">
          <?= e($editShowtimeId > 0 ? t('admin.edit_showtime', ['id' => $editShowtimeId]) : t('admin.add_showtime')) ?>
        </h2>
        <?php if ($editShowtimeId > 0): ?>
          <a href="<?= e(lang_url('admin')) ?>" class="btn btn-sf-secondary btn-sm"><?= e(t('common.cancel')) ?></a>
        <?php endif; ?>
      </div>

      <?php if ($showtimeError !== null): ?>
        <div class="alert alert-danger rounded-3 py-2 small" role="alert"><?= e($showtimeError) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(lang_url('admin')) ?>">
        <?= Csrf::input() ?>
        <input type="hidden" name="action" value="<?= $editShowtimeId > 0 ? 'update_showtime' : 'add_showtime' ?>">
        <?php if ($editShowtimeId > 0): ?>
          <input type="hidden" name="showtime_id" value="<?= $editShowtimeId ?>">
        <?php endif; ?>

        <div class="row g-3">
          <div class="col-md-6">
            <label for="movieId" class="form-label small text-secondary"><?= e(t('admin.movie_label')) ?></label>
            <select class="form-select" id="movieId" name="movie_id" required>
              <option value="">-- <?= e(t('admin.select_movie')) ?> --</option>
              <?php foreach ($movies as $m): ?>
                <option value="<?= (int) $m['id'] ?>" <?= ((string) $m['id'] === $selectedMovieId) ? 'selected' : '' ?>>
                  <?= e($m['title']) ?> (<?= e(t('common.minutes', ['min' => (int) $m['duration_min']])) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-md-6">
            <label for="hallId" class="form-label small text-secondary"><?= e(t('admin.hall_label')) ?></label>
            <select class="form-select" id="hallId" name="hall_id" required>
              <option value="">-- <?= e(t('admin.select_hall')) ?> --</option>
              <?php foreach ($halls as $h): ?>
                <option
                  value="<?= (int) $h['id'] ?>"
                  data-has-vip="<?= !empty($h['has_vip']) ? '1' : '0' ?>"
                  data-has-sofa="<?= !empty($h['has_sofa']) ? '1' : '0' ?>"
                  <?= ((string) $h['id'] === $selectedHallId) ? 'selected' : '' ?>
                >
                  <?= e($h['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-md-6">
            <label for="startDate" class="form-label small text-secondary"><?= e(t('admin.date_label')) ?></label>
            <input type="date" class="form-control" id="startDate" name="start_date" value="<?= e($startDateInput) ?>" required>
          </div>

          <div class="col-6 col-md-3">
            <label for="startHour" class="form-label small text-secondary"><?= e(t('admin.hour_label')) ?></label>
            <select class="form-select" id="startHour" name="start_hour" required>
              <?php for ($h = 0; $h <= 23; $h++): ?>
                <?php $hh = str_pad((string) $h, 2, '0', STR_PAD_LEFT); ?>
                <option value="<?= $hh ?>" <?= ($hh === $startHourInput) ? 'selected' : '' ?>><?= $hh ?></option>
              <?php endfor; ?>
            </select>
          </div>

          <div class="col-6 col-md-3">
            <label for="startMinute" class="form-label small text-secondary"><?= e(t('admin.minute_label')) ?></label>
            <select class="form-select" id="startMinute" name="start_minute" required>
              <?php for ($m = 0; $m <= 59; $m++): ?>
                <?php $mm = str_pad((string) $m, 2, '0', STR_PAD_LEFT); ?>
                <option value="<?= $mm ?>" <?= ($mm === $startMinuteInput) ? 'selected' : '' ?>><?= $mm ?></option>
              <?php endfor; ?>
            </select>
          </div>

          <div class="col-sm-4">
            <label for="priceStandard" class="form-label small text-secondary"><?= e(t('admin.price_std')) ?></label>
            <input type="number" step="0.01" min="1" class="form-control" id="priceStandard" name="price_standard" value="<?= e($priceStandard) ?>" required>
          </div>

          <div class="col-sm-4">
            <label for="priceVip" class="form-label small text-secondary"><?= e(t('admin.price_vip')) ?></label>
            <input type="number" step="0.01" min="0" class="form-control" id="priceVip" name="price_vip" value="<?= e($priceVip) ?>">
          </div>

          <div class="col-sm-4">
            <label for="priceSofa" class="form-label small text-secondary"><?= e(t('admin.price_sofa')) ?></label>
            <input type="number" step="0.01" min="0" class="form-control" id="priceSofa" name="price_sofa" value="<?= e($priceSofa) ?>">
          </div>
        </div>

        <button type="submit" class="btn btn-sf-primary w-100 mt-4">
          <?= e($editShowtimeId > 0 ? t('admin.update_showtime') : t('admin.save_showtime')) ?>
        </button>
      </form>
    </div>
  </div>
</div>

<!-- Movies Table -->
<div class="sf-surface p-4 mb-4">
  <h2 class="h5 fw-semibold mb-3"><?= e(t('admin.movies_list', ['count' => count($movies)])) ?></h2>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small">
      <thead>
        <tr class="text-secondary">
          <th>#</th>
          <th><?= e(t('admin.movie_label')) ?></th>
          <th><?= e(t('admin.duration')) ?></th>
          <th><?= e(t('admin.col_showtimes')) ?></th>
          <th class="text-end"><?= e(t('admin.col_actions')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($movies as $m): ?>
          <tr>
            <td><?= (int) $m['id'] ?></td>
            <td>
              <div class="d-flex align-items-center gap-2">
                <img src="<?= e(poster_src($m['poster_url'])) ?>" alt="" width="30" height="45" class="rounded object-fit-cover">
                <span class="fw-medium"><?= e($m['title']) ?></span>
              </div>
            </td>
            <td><?= e(t('common.minutes', ['min' => (int) $m['duration_min']])) ?></td>
            <td><?= (int) $m['showtime_count'] ?></td>
            <td class="text-end text-nowrap">
              <a href="<?= e(lang_url('admin') . '?edit_movie=' . (int) $m['id'] . '#movieFormCard') ?>" class="btn btn-sf-secondary btn-sm">
                <?= e(t('common.edit')) ?>
              </a>
              <form method="post" action="<?= e(lang_url('admin')) ?>" class="d-inline" onsubmit="return confirm('<?= e(t('admin.confirm_del_movie')) ?>');">
                <?= Csrf::input() ?>
                <input type="hidden" name="action" value="delete_movie">
                <input type="hidden" name="movie_id" value="<?= (int) $m['id'] ?>">
                <button type="submit" class="btn btn-sf-danger-outline btn-sm"><?= e(t('common.delete')) ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Showtimes Table -->
<div class="sf-surface p-4">
  <h2 class="h5 fw-semibold mb-3"><?= e(t('admin.showtimes_list')) ?></h2>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small">
      <thead>
        <tr class="text-secondary">
          <th>#</th>
          <th><?= e(t('admin.movie_label')) ?></th>
          <th><?= e(t('admin.hall_label')) ?></th>
          <th><?= e(t('checkout.datetime')) ?></th>
          <th class="text-end"><?= e(t('common.standard')) ?></th>
          <th class="text-end"><?= e(t('common.vip')) ?></th>
          <th class="text-end">Sofa</th>
          <th><?= e(t('admin.col_status')) ?></th>
          <th class="text-end"><?= e(t('admin.col_actions')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($showtimes as $st): ?>
          <tr>
            <td><?= (int) $st['id'] ?></td>
            <td class="fw-medium"><?= e($st['movie_title']) ?></td>
            <td><?= render_hall_name($st['hall_name']) ?></td>
            <td>
              <?= e(format_thai_date($st['starts_at'])) ?>
              <?= e(format_time($st['starts_at'])) ?>–<?= e(format_time($st['ends_at'])) ?>
            </td>
            <td class="text-end">฿<?= number_format((float) $st['price_standard'], 0) ?></td>
            <td class="text-end"><?= (float) $st['price_vip'] > 0 ? '฿' . number_format((float) $st['price_vip'], 0) : '—' ?></td>
            <td class="text-end"><?= (float) $st['price_sofa'] > 0 ? '฿' . number_format((float) $st['price_sofa'], 0) : '—' ?></td>
            <td>
              <?php if ((bool) $st['is_started']): ?>
                <span class="badge text-bg-light text-secondary border rounded-pill"><?= e(t('admin.status_started')) ?></span>
              <?php else: ?>
                <span class="badge text-bg-success rounded-pill"><?= e(t('admin.status_open')) ?></span>
              <?php endif; ?>
              <?php if ((int) $st['booking_count'] > 0): ?>
                <span class="badge text-bg-light text-dark border rounded-pill ms-1">
                  <?= e(t('admin.bookings_badge', ['count' => (int) $st['booking_count']])) ?>
                </span>
              <?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <a href="<?= e(lang_url('admin') . '?edit_showtime=' . (int) $st['id'] . '#showtimeFormCard') ?>" class="btn btn-sf-secondary btn-sm">
                <?= e(t('common.edit')) ?>
              </a>
              <form method="post" action="<?= e(lang_url('admin')) ?>" class="d-inline" onsubmit="return confirm('<?= e(t('admin.confirm_del_st')) ?>');">
                <?= Csrf::input() ?>
                <input type="hidden" name="action" value="delete_showtime">
                <input type="hidden" name="showtime_id" value="<?= (int) $st['id'] ?>">
                <button type="submit" class="btn btn-sf-danger-outline btn-sm"><?= e(t('common.delete')) ?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<script src="<?= e(base_url('assets/js/admin_showtime.js')) ?>"></script>

<?php require __DIR__ . '/../../views/footer.php'; ?>
