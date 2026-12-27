<?php

declare(strict_types=1);

namespace App\Modules\Showtimes\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Modules\Movies\Models\MovieModel;
use App\Modules\Showtimes\Services\ShowtimeService;

/**
 * HTTP controller for displaying upcoming showtimes for a selected movie.
 */
final class ShowtimeController extends Controller
{
    public function __construct(
        private readonly MovieModel $movies,
        private readonly ShowtimeService $showtimeService
    ) {
    }

    public function index(Request $request): void
    {
        $movieId = $request->queryInt('movie_id');
        if ($movieId <= 0) {
            $this->redirectTo('');
        }

        $movie = $this->movies->find($movieId);
        if ($movie === null) {
            $this->abort(404, t('showtimes.not_found'));
        }

        $groupedShowtimes = $this->showtimeService->getUpcomingGroupedByDate($movieId);

        $this->render('Showtimes/showtimes', [
            'pageTitle'        => t('showtimes.title', ['movie' => $movie['title']]),
            'movie'            => $movie,
            'groupedShowtimes' => $groupedShowtimes,
        ]);
    }
}
