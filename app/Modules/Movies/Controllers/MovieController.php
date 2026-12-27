<?php

declare(strict_types=1);

namespace App\Modules\Movies\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Modules\Movies\Services\MovieService;
use Throwable;

/**
 * HTTP controller for the Home / Movie Catalog page.
 */
final class MovieController extends Controller
{
    public function __construct(private readonly MovieService $movieService)
    {
    }

    public function index(Request $request): void
    {
        $movies = [];
        $dbError = null;

        try {
            $movies = $this->movieService->getCatalogWithUpcomingShowtimes();
        } catch (Throwable $e) {
            $dbError = t('error.db');
        }

        $this->render('Movies/index', [
            'pageTitle' => t('home.title'),
            'movies'    => $movies,
            'dbError'   => $dbError,
        ]);
    }
}
