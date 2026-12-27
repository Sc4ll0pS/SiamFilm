<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Administration\Controllers\AdminController;
use App\Modules\Auth\Controllers\AuthController;
use App\Modules\Bookings\Controllers\BookingController;
use App\Modules\Movies\Controllers\MovieController;
use App\Modules\Pages\Controllers\PageController;
use App\Modules\Seats\Controllers\SeatController;
use App\Modules\Showtimes\Controllers\ShowtimeController;
use App\Modules\Tickets\Controllers\TicketController;

/**
 * Centralized Web Routes (compatible with both clean slugs and legacy .php URLs).
 *
 * @var Router $router
 */

// Movies / Home
$router->add('GET', ['', 'index.php'], [MovieController::class, 'index']);

// Auth
$router->add('GET', ['login', 'login.php'], [AuthController::class, 'showLogin']);
$router->add('POST', ['login', 'login.php'], [AuthController::class, 'login']);
$router->add('GET', ['register', 'register.php'], [AuthController::class, 'showRegister']);
$router->add('POST', ['register', 'register.php'], [AuthController::class, 'register']);
$router->add('POST', ['logout', 'logout.php'], [AuthController::class, 'logout']);

// Showtimes & Seats
$router->add('GET', ['showtimes', 'showtimes.php'], [ShowtimeController::class, 'index']);
$router->add('GET', ['seats', 'seats.php'], [SeatController::class, 'show']);

// Bookings, Checkout Agreement + Coupons & Demo Payment
$router->add('POST', ['book', 'book.php'], [BookingController::class, 'create']);
$router->add('GET', ['checkout', 'checkout.php'], [BookingController::class, 'showCheckout']);
$router->add('POST', ['checkout', 'checkout.php'], [BookingController::class, 'handleCheckout']);
$router->add('GET', ['payment', 'payment.php'], [BookingController::class, 'showPayment']);
$router->add('POST', ['payment', 'payment.php'], [BookingController::class, 'handlePayment']);

// Tickets & Staff Scanner
$router->add('GET', ['my-tickets', 'my_tickets', 'my_tickets.php'], [TicketController::class, 'myTickets']);
$router->add('GET', ['ticket', 'ticket.php'], [TicketController::class, 'show']);
$router->add('GET', ['scan', 'scan.php'], [TicketController::class, 'showScanner']);

// Administration
$router->add('GET', ['admin', 'admin/index.php'], [AdminController::class, 'index']);
$router->add('POST', ['admin', 'admin/index.php'], [AdminController::class, 'handleAction']);

// Policy & Support Pages
$router->add('GET', ['terms', 'terms.php'], [PageController::class, 'terms']);
$router->add('GET', ['support', 'support.php'], [PageController::class, 'support']);
