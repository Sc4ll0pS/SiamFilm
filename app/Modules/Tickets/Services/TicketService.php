<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Services;

use App\Modules\Tickets\Models\TicketModel;

/**
 * Staff QR ticket verification service enforcing atomic single-use entry (FR-12 / AC-20).
 */
final class TicketService
{
    public function __construct(private readonly TicketModel $tickets)
    {
    }

    /**
     * @return array{ok: bool, state: string, message: string, ticket?: array<string, mixed>}
     */
    public function verifyAndUse(string $rawCode): array
    {
        $code = strtoupper(trim($rawCode));
        if ($code === '') {
            return ['ok' => false, 'state' => 'empty', 'message' => t('scan.err_empty')];
        }

        if ($this->tickets->markUsedAtomically($code) === 1) {
            return [
                'ok'      => true,
                'state'   => 'valid',
                'message' => t('scan.valid_msg'),
                'ticket'  => $this->tickets->findSummaryByCode($code),
            ];
        }

        $existing = $this->tickets->findSummaryByCode($code);
        if ($existing === null) {
            return ['ok' => false, 'state' => 'not_found', 'message' => t('scan.err_not_found')];
        }

        if ($existing['used_at'] !== null) {
            return [
                'ok'      => false,
                'state'   => 'already_used',
                'message' => t('scan.used_msg', ['time' => $existing['used_at']]),
                'ticket'  => $existing,
            ];
        }

        return [
            'ok'      => false,
            'state'   => 'invalid_status',
            'message' => t('scan.err_unpaid'),
            'ticket'  => $existing,
        ];
    }
}
