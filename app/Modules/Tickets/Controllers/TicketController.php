<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Controllers;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Request;
use App\Core\SessionAuth;
use App\Modules\Bookings\Services\BookingService;
use App\Modules\Tickets\Services\TicketService;
use Throwable;

/**
 * HTTP controller for My Tickets, E-Ticket QR view, and Staff QR Scanner (page + API).
 */
final class TicketController extends Controller
{
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly TicketService $ticketService
    ) {
    }

    public function myTickets(Request $request): void
    {
        SessionAuth::requireLogin();

        $bookings = $this->bookingService->getUserBookings(SessionAuth::id());

        $this->render('Tickets/my_tickets', [
            'pageTitle' => t('my_tickets.title'),
            'bookings'  => $bookings,
        ]);
    }

    public function show(Request $request): void
    {
        SessionAuth::requireLogin();

        $bookingId = $request->queryInt('id');
        if ($bookingId <= 0) {
            $this->redirectTo('my-tickets');
        }

        $lookup = $this->bookingService->getBookingForUser($bookingId, SessionAuth::id());
        if ($lookup['status'] === 'not_found') {
            $this->abort(404, t('ticket.not_found'));
        }
        if ($lookup['status'] === 'forbidden') {
            $this->abort(403, t('ticket.forbidden'));
        }

        $booking = $lookup['booking'];
        $seatLabels = array_map(
            static fn ($s) => ($s['seat_type'] === 'sofa' ? 'SF' . (int) $s['seat_no'] : $s['row_label'] . $s['seat_no']),
            $lookup['seats']
        );

        $this->render('Tickets/ticket', [
            'pageTitle'  => t('ticket.title', ['id' => $booking['id']]),
            'booking'    => $booking,
            'seatLabels' => $seatLabels,
        ]);
    }

    public function showScanner(Request $request): void
    {
        SessionAuth::requireRole(['staff', 'admin']);

        $this->render('Tickets/scan', [
            'pageTitle' => t('scan.title'),
        ]);
    }

    public function apiScan(Request $request): void
    {
        SessionAuth::requireRole(['staff', 'admin'], true);
        Csrf::requireValid(true);

        $rawCode = (string) $request->post('ticket_code', '');
        if ($rawCode === '') {
            $jsonBody = $request->jsonBody();
            if (isset($jsonBody['ticket_code'])) {
                $rawCode = (string) $jsonBody['ticket_code'];
            }
        }

        try {
            $result = $this->ticketService->verifyAndUse($rawCode);
            $this->json($result);
        } catch (Throwable $e) {
            $this->json([
                'ok'      => false,
                'state'   => 'error',
                'message' => t('scan.err_network'),
            ], 500);
        }
    }
}
