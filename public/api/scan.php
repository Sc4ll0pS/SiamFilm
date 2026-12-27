<?php

declare(strict_types=1);

require_once __DIR__ . '/../../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

Auth::requireRole(['staff', 'admin'], true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => t('error.method_not_allowed')], JSON_UNESCAPED_UNICODE);
    exit;
}

Csrf::requireValid(true);

$rawCode = (string) ($_POST['ticket_code'] ?? '');
if ($rawCode === '') {
    $jsonBody = json_decode(file_get_contents('php://input') ?: '', true);
    if (is_array($jsonBody) && isset($jsonBody['ticket_code'])) {
        $rawCode = (string) $jsonBody['ticket_code'];
    }
}

try {
    $result = TicketScannerService::verifyAndUse($rawCode);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'state'   => 'error',
        'message' => t('scan.err_network'),
    ], JSON_UNESCAPED_UNICODE);
}
