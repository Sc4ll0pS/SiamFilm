<?php

declare(strict_types=1);

namespace App\Modules\Seats\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Modules\Seats\Services\SeatService;
use Throwable;

/**
 * HTTP controller for the interactive Seat Map page and JSON availability API.
 */
final class SeatController extends Controller
{
    public function __construct(private readonly SeatService $seatService)
    {
    }

    public function show(Request $request): void
    {
        $showtimeId = $request->queryInt('showtime_id');
        if ($showtimeId <= 0) {
            $this->redirectTo('');
        }

        $map = $this->seatService->getSeatMap($showtimeId);
        if ($map === null) {
            $this->abort(404, t('seats.not_found'));
        }

        $showtime = $map['showtime'];
        $hallUpper = strtoupper(trim($showtime['hall_name']));

        $this->render('Seats/seats', [
            'pageTitle' => t('seats.title', ['movie' => $showtime['movie_title']]),
            'showtime'  => $showtime,
            'rows'      => $map['rows'],
            'isStarted' => $showtime['is_started'],
            'isIUltra'  => ($hallUpper === 'IULTRA'),
            'is4DXS'    => ($hallUpper === '4DXS'),
        ]);
    }

    public function apiStatus(Request $request): void
    {
        $showtimeId = $request->queryInt('showtime_id');
        if ($showtimeId <= 0) {
            $this->json(['ok' => false, 'error' => t('seats.not_found')], 400);
        }

        try {
            $map = $this->seatService->getSeatMap($showtimeId);
            if ($map === null) {
                $this->json(['ok' => false, 'error' => t('seats.not_found')], 404);
            }

            $this->json([
                'ok'       => true,
                'showtime' => [
                    'id'             => $map['showtime']['id'],
                    'is_started'     => $map['showtime']['is_started'],
                    'price_standard' => (float) $map['showtime']['price_standard'],
                    'price_vip'      => (float) $map['showtime']['price_vip'],
                    'price_sofa'     => (float) $map['showtime']['price_sofa'],
                ],
                'rows'     => $map['rows'],
            ]);
        } catch (Throwable $e) {
            $this->json(['ok' => false, 'error' => t('seats.refresh_error')], 500);
        }
    }
}
