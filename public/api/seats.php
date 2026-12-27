<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$showtimeId = filter_input(INPUT_GET, 'showtime_id', FILTER_VALIDATE_INT);
if (!$showtimeId || $showtimeId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => t('seats.not_found')], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $map = SeatService::getSeatMap($showtimeId);
    if ($map === null) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => t('seats.not_found')], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'ok' => true,
        'showtime' => [
            'id'             => $map['showtime']['id'],
            'is_started'     => $map['showtime']['is_started'],
            'price_standard' => (float) $map['showtime']['price_standard'],
            'price_vip'      => (float) $map['showtime']['price_vip'],
        ],
        'rows' => $map['rows'],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => t('seats.refresh_error')], JSON_UNESCAPED_UNICODE);
}
