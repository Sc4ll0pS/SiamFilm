<?php

declare(strict_types=1);

use App\Core\Autoloader;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\Lang;
use App\Modules\Administration\Controllers\AdminController;
use App\Modules\Auth\Controllers\AuthController;
use App\Modules\Auth\Services\AuthService;
use App\Modules\Bookings\Controllers\BookingController;
use App\Modules\Bookings\Models\BookingModel;
use App\Modules\Bookings\Models\CouponModel;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Cinemas\Models\HallModel;
use App\Modules\Movies\Controllers\MovieController;
use App\Modules\Movies\Models\MovieModel;
use App\Modules\Movies\Services\MovieService;
use App\Modules\Pages\Controllers\PageController;
use App\Modules\Seats\Controllers\SeatController;
use App\Modules\Seats\Models\SeatModel;
use App\Modules\Seats\Services\SeatService;
use App\Modules\Showtimes\Controllers\ShowtimeController;
use App\Modules\Showtimes\Models\ShowtimeModel;
use App\Modules\Showtimes\Services\ShowtimeService;
use App\Modules\Tickets\Controllers\TicketController;
use App\Modules\Tickets\Models\TicketModel;
use App\Modules\Tickets\Services\TicketService;
use App\Modules\Users\Models\UserModel;

// Enforce Thailand timezone (+07:00) in PHP (NFR-08)
date_default_timezone_set('Asia/Bangkok');

require_once __DIR__ . '/Core/Autoloader.php';
Autoloader::register(__DIR__);

Env::load(dirname(__DIR__) . '/.env');
require_once __DIR__ . '/Core/Helpers.php';
Lang::init();

// Start session with safe cookie defaults
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Build Dependency Injection Container
$container = new Container();

$container->singleton(PDO::class, static fn (): PDO => Database::getConnection());

// Models
$container->singleton(UserModel::class, static fn (Container $c) => new UserModel($c->pdo()));
$container->singleton(MovieModel::class, static fn (Container $c) => new MovieModel($c->pdo()));
$container->singleton(HallModel::class, static fn (Container $c) => new HallModel($c->pdo()));
$container->singleton(ShowtimeModel::class, static fn (Container $c) => new ShowtimeModel($c->pdo()));
$container->singleton(SeatModel::class, static fn (Container $c) => new SeatModel($c->pdo()));
$container->singleton(BookingModel::class, static fn (Container $c) => new BookingModel($c->pdo()));
$container->singleton(CouponModel::class, static fn (Container $c) => new CouponModel($c->pdo()));
$container->singleton(TicketModel::class, static fn (Container $c) => new TicketModel($c->pdo()));

// Services
$container->singleton(AuthService::class, static fn (Container $c) => new AuthService($c->make(UserModel::class)));
$container->singleton(MovieService::class, static fn (Container $c) => new MovieService(
    $c->make(MovieModel::class),
    $c->make(ShowtimeModel::class)
));
$container->singleton(ShowtimeService::class, static fn (Container $c) => new ShowtimeService(
    $c->pdo(),
    $c->make(ShowtimeModel::class),
    $c->make(HallModel::class),
    $c->make(MovieModel::class),
    $c->make(BookingModel::class)
));
$container->singleton(SeatService::class, static fn (Container $c) => new SeatService(
    $c->pdo(),
    $c->make(ShowtimeModel::class),
    $c->make(SeatModel::class),
    $c->make(BookingModel::class)
));
$container->singleton(BookingService::class, static fn (Container $c) => new BookingService(
    $c->pdo(),
    $c->make(BookingModel::class),
    $c->make(ShowtimeModel::class),
    $c->make(SeatModel::class),
    $c->make(CouponModel::class),
    $c->make(SeatService::class)
));
$container->singleton(TicketService::class, static fn (Container $c) => new TicketService($c->make(TicketModel::class)));

// Controllers
$container->singleton(AuthController::class, static fn (Container $c) => new AuthController($c->make(AuthService::class)));
$container->singleton(MovieController::class, static fn (Container $c) => new MovieController($c->make(MovieService::class)));
$container->singleton(ShowtimeController::class, static fn (Container $c) => new ShowtimeController(
    $c->make(MovieModel::class),
    $c->make(ShowtimeService::class)
));
$container->singleton(SeatController::class, static fn (Container $c) => new SeatController($c->make(SeatService::class)));
$container->singleton(BookingController::class, static fn (Container $c) => new BookingController($c->make(BookingService::class)));
$container->singleton(TicketController::class, static fn (Container $c) => new TicketController(
    $c->make(BookingService::class),
    $c->make(TicketService::class)
));
$container->singleton(AdminController::class, static fn (Container $c) => new AdminController(
    $c->make(MovieService::class),
    $c->make(ShowtimeService::class),
    $c->make(HallModel::class)
));
$container->singleton(PageController::class, static fn () => new PageController());

return $container;
