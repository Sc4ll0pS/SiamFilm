<?php

declare(strict_types=1);

namespace App\Modules\Movies\Services;

use App\Modules\Movies\Models\MovieModel;
use App\Modules\Showtimes\Models\ShowtimeModel;

/**
 * Movie catalog and CRUD business logic.
 */
final class MovieService
{
    public function __construct(
        private readonly MovieModel $movies,
        private readonly ShowtimeModel $showtimes
    ) {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getCatalogWithUpcomingShowtimes(): array
    {
        $movies = $this->movies->all();
        $upcoming = $this->showtimes->upcomingAll();

        $byMovie = [];
        foreach ($upcoming as $st) {
            $byMovie[(int) $st['movie_id']][] = $st;
        }

        foreach ($movies as &$movie) {
            $movie['id'] = (int) $movie['id'];
            $movie['duration_min'] = (int) $movie['duration_min'];
            $movie['showtimes'] = $byMovie[$movie['id']] ?? [];
        }
        unset($movie);

        return $movies;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllWithShowtimeCount(): array
    {
        return $this->movies->allWithShowtimeCount();
    }

    public function find(int $movieId): ?array
    {
        return $this->movies->find($movieId);
    }

    /**
     * @return array{ok: bool, movie_id?: int, error?: string}
     */
    public function create(string $title, int $durationMin, string $posterUrl): array
    {
        $v = $this->validate($title, $durationMin, $posterUrl);
        if (!$v['ok']) {
            return ['ok' => false, 'error' => $v['error']];
        }

        $id = $this->movies->create($v['title'], $v['duration_min'], $v['poster_url']);
        return ['ok' => true, 'movie_id' => $id];
    }

    /**
     * @return array{ok: bool, http_code: int, error?: string}
     */
    public function update(int $movieId, string $title, int $durationMin, string $posterUrl): array
    {
        if ($movieId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_movie_nf')];
        }

        $v = $this->validate($title, $durationMin, $posterUrl);
        if (!$v['ok']) {
            return ['ok' => false, 'http_code' => 400, 'error' => $v['error']];
        }

        if ($this->movies->find($movieId) === null) {
            return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_movie_nf')];
        }

        $this->movies->update($movieId, $v['title'], $v['duration_min'], $v['poster_url']);
        return ['ok' => true, 'http_code' => 200];
    }

    /**
     * @return array{ok: bool, http_code: int, error?: string}
     */
    public function delete(int $movieId): array
    {
        if ($movieId <= 0) {
            return ['ok' => false, 'http_code' => 400, 'error' => t('admin.err_movie_nf')];
        }

        if ($this->showtimes->countByMovie($movieId) > 0) {
            return ['ok' => false, 'http_code' => 409, 'error' => t('admin.err_movie_has_st')];
        }

        if ($this->movies->delete($movieId) === 0) {
            return ['ok' => false, 'http_code' => 404, 'error' => t('admin.err_movie_nf')];
        }

        return ['ok' => true, 'http_code' => 200];
    }

    /**
     * @return array{ok: bool, title?: string, duration_min?: int, poster_url?: string, error?: string}
     */
    private function validate(string $title, int $durationMin, string $posterUrl): array
    {
        $title = trim($title);
        $posterUrl = trim($posterUrl);

        if ($title === '' || mb_strlen($title) > 200) {
            return ['ok' => false, 'error' => t('admin.err_movie_title')];
        }

        if ($durationMin < 1 || $durationMin > 600) {
            return ['ok' => false, 'error' => t('admin.err_duration')];
        }

        if ($posterUrl !== '') {
            if (strlen($posterUrl) > 500) {
                return ['ok' => false, 'error' => t('admin.err_poster_len')];
            }
            $isHttp = str_starts_with($posterUrl, 'http://') || str_starts_with($posterUrl, 'https://');
            $isLocalAsset = str_starts_with($posterUrl, 'assets/');
            if (!$isHttp && !$isLocalAsset) {
                return ['ok' => false, 'error' => t('admin.err_poster_scheme')];
            }
        } else {
            $posterUrl = 'assets/img/poster-1.svg';
        }

        return [
            'ok'           => true,
            'title'        => $title,
            'duration_min' => $durationMin,
            'poster_url'   => $posterUrl,
        ];
    }
}
