<?php

declare(strict_types=1);

/**
 * Staff QR ticket verification & atomic single-use check (FR-12 / AC-20).
 */
class TicketScannerService
{
    /**
     * Atomically mark a paid, unused ticket as used.
     * Uses: UPDATE bookings SET used_at = NOW() WHERE ticket_code = ? AND status = 'paid' AND used_at IS NULL
     * Passes strictly when rowCount() === 1.
     *
     * @return array{ok: bool, state: string, message: string, ticket?: array<string, mixed>}
     */
    public static function verifyAndUse(string $rawCode): array
    {
        $code = strtoupper(trim($rawCode));
        if ($code === '') {
            return [
                'ok'      => false,
                'state'   => 'empty',
                'message' => 'กรุณาสแกนหรือกรอกรหัสตั๋ว',
            ];
        }

        $pdo = Database::getConnection();

        $update = $pdo->prepare(
            "UPDATE bookings
             SET used_at = NOW()
             WHERE ticket_code = ? AND status = 'paid' AND used_at IS NULL"
        );
        $update->execute([$code]);

        if ($update->rowCount() === 1) {
            $ticket = self::fetchTicketSummary($pdo, $code);
            return [
                'ok'      => true,
                'state'   => 'valid',
                'message' => 'ตรวจตั๋วผ่าน! ยินดีต้อนรับเข้าชมภาพยนตร์',
                'ticket'  => $ticket,
            ];
        }

        // Not updated: determine exact reason (already used vs not found vs unpaid)
        $existing = self::fetchTicketSummary($pdo, $code);
        if ($existing === null) {
            return [
                'ok'      => false,
                'state'   => 'not_found',
                'message' => 'ไม่พบรหัสตั๋วนี้ในระบบ',
            ];
        }

        if ($existing['used_at'] !== null) {
            return [
                'ok'      => false,
                'state'   => 'already_used',
                'message' => 'ตั๋วนี้ถูกใช้ไปแล้ว (เมื่อ ' . $existing['used_at'] . ')',
                'ticket'  => $existing,
            ];
        }

        return [
            'ok'      => false,
            'state'   => 'invalid_status',
            'message' => 'ตั๋วนี้ไม่อยู่ในสถานะชำระเงินแล้ว',
            'ticket'  => $existing,
        ];
    }

    private static function fetchTicketSummary(PDO $pdo, string $ticketCode): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT b.id, b.status, b.ticket_code, b.used_at, b.total,
                    u.name AS customer_name,
                    s.starts_at, s.ends_at,
                    m.title AS movie_title,
                    h.name AS hall_name,
                    GROUP_CONCAT(CONCAT(se.row_label, se.seat_no) ORDER BY se.row_label, se.seat_no SEPARATOR ', ') AS seat_labels
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             JOIN showtimes s ON s.id = b.showtime_id
             JOIN movies m ON m.id = s.movie_id
             JOIN halls h ON h.id = s.hall_id
             LEFT JOIN booking_seats bs ON bs.booking_id = b.id
             LEFT JOIN seats se ON se.id = bs.seat_id
             WHERE b.ticket_code = ?
             GROUP BY b.id
             LIMIT 1"
        );
        $stmt->execute([$ticketCode]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
