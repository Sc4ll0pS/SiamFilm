<?php

declare(strict_types=1);

namespace App\Modules\Administration\Controllers;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\SessionAuth;
use App\Modules\Cinemas\Models\HallModel;
use App\Modules\Movies\Services\MovieService;
use App\Modules\Showtimes\Services\ShowtimeService;

/**
 * HTTP controller for Admin Movie & Showtime CRUD dashboard (admin role only).
 */
final class AdminController extends Controller
{
    public function __construct(
        private readonly MovieService $movieService,
        private readonly ShowtimeService $showtimeService,
        private readonly HallModel $halls
    ) {
    }

    public function index(Request $request): void
    {
        SessionAuth::requireRole('admin');

        $state = $this->defaultFormState();
        $editMovieId = $request->queryInt('edit_movie');
        $editShowtimeId = $request->queryInt('edit_showtime');

        if ($editMovieId > 0) {
            $movie = $this->movieService->find($editMovieId);
            if ($movie !== null) {
                $state['editMovieId'] = $editMovieId;
                $state['movieTitle'] = $movie['title'];
                $state['durationMin'] = (string) $movie['duration_min'];
                $state['posterUrl'] = (string) ($movie['poster_url'] ?? '');
            } else {
                Flash::set('warning', t('admin.err_movie_nf'));
            }
        }

        if ($editShowtimeId > 0) {
            $st = $this->showtimeService->find($editShowtimeId);
            if ($st !== null) {
                $state['editShowtimeId'] = $editShowtimeId;
                $state['selectedMovieId'] = (string) $st['movie_id'];
                $state['selectedHallId'] = (string) $st['hall_id'];
                $ts = strtotime($st['starts_at']);
                if ($ts !== false) {
                    $state['startDateInput'] = date('Y-m-d', $ts);
                    $state['startHourInput'] = date('H', $ts);
                    $state['startMinuteInput'] = date('i', $ts);
                }
                $state['priceStandard'] = (string) (float) $st['price_standard'];
                $state['priceVip'] = (string) (float) $st['price_vip'];
                $state['priceSofa'] = (string) (float) ($st['price_sofa'] ?? 0);
            } else {
                Flash::set('warning', t('admin.err_st_nf'));
            }
        }

        $this->renderDashboard($state, 200);
    }

    public function handleAction(Request $request): void
    {
        SessionAuth::requireRole('admin');
        Csrf::requireValid();

        $state = $this->defaultFormState();
        $action = (string) $request->post('action', '');

        if ($action === 'add_movie' || $action === 'update_movie') {
            $state['movieTitle'] = (string) $request->post('title', '');
            $state['durationMin'] = (string) $request->post('duration_min', '');
            $state['posterUrl'] = (string) $request->post('poster_url', '');

            if ($action === 'update_movie') {
                $movieId = $request->postInt('movie_id');
                $state['editMovieId'] = $movieId;
                $res = $this->movieService->update($movieId, $state['movieTitle'], (int) $state['durationMin'], $state['posterUrl']);
                if ($res['ok']) {
                    Flash::set('success', t('admin.flash_movie_upd', ['id' => $movieId]));
                    $this->redirectTo('admin');
                }
                $state['movieError'] = $res['error'] ?? '';
                $this->renderDashboard($state, $res['http_code']);
                return;
            }

            $res = $this->movieService->create($state['movieTitle'], (int) $state['durationMin'], $state['posterUrl']);
            if ($res['ok']) {
                Flash::set('success', t('admin.flash_movie_added'));
                $this->redirectTo('admin');
            }
            $state['movieError'] = $res['error'] ?? '';
            $this->renderDashboard($state, 400);
            return;
        }

        if ($action === 'delete_movie') {
            $targetId = $request->postInt('movie_id');
            $res = $this->movieService->delete($targetId);
            if ($res['ok']) {
                Flash::set('success', t('admin.flash_movie_del', ['id' => $targetId]));
            } else {
                Flash::set('danger', $res['error'] ?? '');
            }
            $this->redirectTo('admin');
        }

        if ($action === 'add_showtime' || $action === 'update_showtime') {
            $state['selectedMovieId'] = (string) $request->post('movie_id', '');
            $state['selectedHallId'] = (string) $request->post('hall_id', '');
            $state['priceStandard'] = (string) $request->post('price_standard', '');
            $state['priceVip'] = (string) $request->post('price_vip', '0');
            $state['priceSofa'] = (string) $request->post('price_sofa', '0');

            $startsAtRaw = (string) $request->post('starts_at', '');
            if ($startsAtRaw !== '') {
                $startsAtInput = $startsAtRaw;
                $parsedTs = strtotime(str_replace('T', ' ', $startsAtRaw));
                if ($parsedTs !== false) {
                    $state['startDateInput'] = date('Y-m-d', $parsedTs);
                    $state['startHourInput'] = date('H', $parsedTs);
                    $state['startMinuteInput'] = date('i', $parsedTs);
                }
            } else {
                $state['startDateInput'] = trim((string) $request->post('start_date', ''));
                $state['startHourInput'] = str_pad(trim((string) $request->post('start_hour', '00')), 2, '0', STR_PAD_LEFT);
                $state['startMinuteInput'] = str_pad(trim((string) $request->post('start_minute', '00')), 2, '0', STR_PAD_LEFT);
                $startsAtInput = "{$state['startDateInput']} {$state['startHourInput']}:{$state['startMinuteInput']}:00";
            }

            if ($action === 'update_showtime') {
                $showtimeId = $request->postInt('showtime_id');
                $state['editShowtimeId'] = $showtimeId;
                $res = $this->showtimeService->update(
                    $showtimeId,
                    (int) $state['selectedMovieId'],
                    (int) $state['selectedHallId'],
                    $startsAtInput,
                    (float) $state['priceStandard'],
                    (float) $state['priceVip'],
                    (float) $state['priceSofa']
                );
                if ($res['ok']) {
                    Flash::set('success', t('admin.flash_st_upd', ['id' => $showtimeId]));
                    $this->redirectTo('admin');
                }
                $state['showtimeError'] = $res['error'] ?? '';
                $this->renderDashboard($state, $res['http_code']);
                return;
            }

            $res = $this->showtimeService->create(
                (int) $state['selectedMovieId'],
                (int) $state['selectedHallId'],
                $startsAtInput,
                (float) $state['priceStandard'],
                (float) $state['priceVip'],
                (float) $state['priceSofa']
            );
            if ($res['ok']) {
                Flash::set('success', t('admin.flash_st_added'));
                $this->redirectTo('admin');
            }
            $state['showtimeError'] = $res['error'] ?? '';
            $this->renderDashboard($state, $res['http_code']);
            return;
        }

        if ($action === 'delete_showtime') {
            $targetId = $request->postInt('showtime_id');
            $res = $this->showtimeService->delete($targetId);
            if ($res['ok']) {
                Flash::set('success', t('admin.flash_st_del', ['id' => $targetId]));
            } else {
                Flash::set('danger', $res['error'] ?? '');
            }
            $this->redirectTo('admin');
        }

        $this->redirectTo('admin');
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultFormState(): array
    {
        $defaultTs = strtotime('+2 hours');
        return [
            'movieError'       => null,
            'showtimeError'    => null,
            'editMovieId'      => 0,
            'editShowtimeId'   => 0,
            'movieTitle'       => '',
            'durationMin'      => '120',
            'posterUrl'        => '',
            'selectedMovieId'  => '',
            'selectedHallId'   => '',
            'startDateInput'   => date('Y-m-d', $defaultTs),
            'startHourInput'   => date('H', $defaultTs),
            'startMinuteInput' => date('i', $defaultTs),
            'priceStandard'    => '180',
            'priceVip'         => '280',
            'priceSofa'        => '600',
        ];
    }

    /**
     * @param array<string, mixed> $state
     */
    private function renderDashboard(array $state, int $status): void
    {
        $state['pageTitle'] = t('admin.title');
        $state['movies'] = $this->movieService->getAllWithShowtimeCount();
        $state['halls'] = $this->halls->allWithTiers();
        $state['showtimes'] = $this->showtimeService->getRecent();

        $this->render('Administration/dashboard', $state, $status);
    }
}
