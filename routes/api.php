<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Seats\Controllers\SeatController;
use App\Modules\Tickets\Controllers\TicketController;

/**
 * Centralized JSON API Routes.
 *
 * @var Router $router
 */

$router->add('GET', ['api/seats', 'api/seats.php'], [SeatController::class, 'apiStatus']);
$router->add('POST', ['api/scan', 'api/scan.php'], [TicketController::class, 'apiScan']);
