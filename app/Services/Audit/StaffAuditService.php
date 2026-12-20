<?php

namespace App\Services\Audit;

use App\Models\AuditEvent;

class StaffAuditService
{
    /**
     * @var list<string>
     */
    public const PACK = [
        'pos.ticket.voided',
        'payment.capture',
        'payment.refund',
        'tenant.access.granted',
        'tenant.access.revoked',
        'hr.correction.approved',
        'hr.payroll.approved',
        'fraud.refund_velocity',
    ];

    /**
     * @return list<array{action: string, count: int}>
     */
    public function pack(): array
    {
        return collect(self::PACK)->map(fn (string $action): array => [
            'action' => $action,
            'count' => AuditEvent::query()->where('action', $action)->count(),
        ])->all();
    }
}
