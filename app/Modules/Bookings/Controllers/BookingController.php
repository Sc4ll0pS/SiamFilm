<?php

declare(strict_types=1);

namespace App\Modules\Bookings\Controllers;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\SessionAuth;
use App\Modules\Bookings\Services\BookingService;

/**
 * HTTP controller for seat hold creation, checkout agreement + coupons, and demo payment.
 */
final class BookingController extends Controller
{
    public function __construct(private readonly BookingService $bookingService)
    {
    }

    public function create(Request $request): void
    {
        SessionAuth::requireLogin();
        Csrf::requireValid();

        $showtimeId = $request->postInt('showtime_id');
        $rawSeatIds = $request->post('seat_ids', []);
        if (!is_array($rawSeatIds)) {
            $rawSeatIds = [];
        }

        $result = $this->bookingService->createBooking(SessionAuth::id(), $showtimeId, $rawSeatIds);
        if ($result['ok']) {
            Flash::set('success', t('book.hold_success'));
            $this->redirectTo('checkout?booking_id=' . (int) $result['booking_id']);
        }

        $this->render('Bookings/book_error', [
            'pageTitle'  => t('book.error_title') . ' | SiamFilm',
            'error'      => $result['error'] ?? '',
            'showtimeId' => $showtimeId,
        ], $result['http_code']);
    }

    public function showCheckout(Request $request): void
    {
        SessionAuth::requireLogin();
        $bookingId = $request->inputInt('booking_id');
        if ($bookingId <= 0) {
            $this->redirectTo('my-tickets');
        }

        $this->renderCheckoutView($bookingId, null, null, '', 200);
    }

    public function handleCheckout(Request $request): void
    {
        SessionAuth::requireLogin();
        Csrf::requireValid();

        $bookingId = $request->inputInt('booking_id');
        if ($bookingId <= 0) {
            $this->redirectTo('my-tickets');
        }

        $action = (string) $request->post('action', 'agree');
        $userId = SessionAuth::id();

        if ($action === 'apply_coupon' || $action === 'remove_coupon') {
            $couponInput = $action === 'remove_coupon' ? '' : (string) $request->post('coupon_code', '');
            $res = $this->bookingService->applyCoupon($bookingId, $userId, $couponInput);

            if ($res['ok']) {
                Flash::set('success', $res['message'] ?? '');
                $this->redirectTo('checkout?booking_id=' . $bookingId);
            }

            if ($res['http_code'] === 403) {
                $this->abort(403, t('payment.err_forbidden'));
            }

            $this->renderCheckoutView($bookingId, null, $res['error'] ?? t('checkout.coupon_invalid'), $couponInput, $res['http_code']);
            return;
        }

        $agreed = ($request->post('agree_no_refund') === '1');
        $res = $this->bookingService->confirmCheckoutAgreement($bookingId, $userId, $agreed);

        if ($res['ok']) {
            $this->redirectTo('payment?booking_id=' . $bookingId);
        }

        if ($res['http_code'] === 403) {
            $this->abort(403, t('payment.err_forbidden'));
        }

        $this->renderCheckoutView($bookingId, $res['error'] ?? t('checkout.err_required'), null, '', $res['http_code']);
    }

    public function showPayment(Request $request): void
    {
        SessionAuth::requireLogin();
        $bookingId = $request->inputInt('booking_id');
        if ($bookingId <= 0) {
            $this->redirectTo('my-tickets');
        }

        $lookup = $this->bookingService->getBookingForUser($bookingId, SessionAuth::id());
        if ($lookup['status'] === 'not_found') {
            $this->abort(404, t('payment.err_not_found'));
        }
        if ($lookup['status'] === 'forbidden') {
            $this->abort(403, t('payment.err_forbidden'));
        }

        $booking = $lookup['booking'];
        $isPending = ($booking['status'] === 'pending' && $booking['remaining_seconds'] > 0);

        if ($isPending && $booking['checkout_agreed_at'] === null) {
            Flash::set('warning', t('payment.err_need_agree'));
            $this->redirectTo('checkout?booking_id=' . $bookingId);
        }

        $this->render('Bookings/payment', [
            'pageTitle'    => t('payment.title', ['id' => $booking['id']]),
            'booking'      => $booking,
            'seats'        => $lookup['seats'],
            'isPending'    => $isPending,
            'paymentError' => null,
        ]);
    }

    public function handlePayment(Request $request): void
    {
        SessionAuth::requireLogin();
        Csrf::requireValid();

        $bookingId = $request->inputInt('booking_id');
        if ($bookingId <= 0) {
            $this->redirectTo('my-tickets');
        }

        $outcome = (string) $request->post('outcome', '');
        $payResult = $this->bookingService->processSimulatedPayment($bookingId, SessionAuth::id(), $outcome);

        if ($payResult['ok']) {
            Flash::set('success', t('payment.success_flash'));
            $this->redirectTo('ticket?id=' . $bookingId);
        }

        if ($payResult['http_code'] === 403) {
            $this->abort(403, t('payment.err_forbidden'));
        }

        $lookup = $this->bookingService->getBookingForUser($bookingId, SessionAuth::id());
        if ($lookup['status'] === 'not_found') {
            $this->abort(404, t('payment.err_not_found'));
        }
        if ($lookup['status'] === 'forbidden') {
            $this->abort(403, t('payment.err_forbidden'));
        }

        $booking = $lookup['booking'];
        $isPending = ($booking['status'] === 'pending' && $booking['remaining_seconds'] > 0);

        $this->render('Bookings/payment', [
            'pageTitle'    => t('payment.title', ['id' => $booking['id']]),
            'booking'      => $booking,
            'seats'        => $lookup['seats'],
            'isPending'    => $isPending,
            'paymentError' => $payResult['error'] ?? t('payment.err_invalid'),
        ], $payResult['http_code']);
    }

    private function renderCheckoutView(
        int $bookingId,
        ?string $agreeError,
        ?string $couponError,
        string $couponInput,
        int $status
    ): void {
        $lookup = $this->bookingService->getBookingForUser($bookingId, SessionAuth::id());
        if ($lookup['status'] === 'not_found') {
            $this->abort(404, t('payment.err_not_found'));
        }
        if ($lookup['status'] === 'forbidden') {
            $this->abort(403, t('payment.err_forbidden'));
        }

        $booking = $lookup['booking'];
        if ($booking['status'] === 'paid') {
            $this->redirectTo('ticket?id=' . $bookingId);
        }

        $seats = $lookup['seats'];
        $seatLabels = array_map(
            static fn ($s) => ($s['seat_type'] === 'sofa' ? 'SF' . (int) $s['seat_no'] : $s['row_label'] . $s['seat_no']),
            $seats
        );
        $isPending = ($booking['status'] === 'pending' && $booking['remaining_seconds'] > 0);
        $hasDiscount = !empty($booking['coupon_code']) && (float) $booking['discount_amount'] > 0;

        $this->render('Bookings/checkout', [
            'pageTitle'   => t('checkout.title', ['id' => $booking['id']]),
            'booking'     => $booking,
            'seatLabels'  => $seatLabels,
            'isPending'   => $isPending,
            'hasDiscount' => $hasDiscount,
            'agreeError'  => $agreeError,
            'couponError' => $couponError,
            'couponInput' => $couponInput,
        ], $status);
    }
}
