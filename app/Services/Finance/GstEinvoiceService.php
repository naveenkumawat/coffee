<?php

namespace App\Services\Finance;

use App\Models\GstEinvoiceDocument;
use App\Models\Order;

class GstEinvoiceService
{
    public function prepare(Order $order): GstEinvoiceDocument
    {
        return GstEinvoiceDocument::query()->firstOrCreate(
            ['order_id' => $order->getKey()],
            [
                'status' => 'simulated_pending',
                'irn' => hash('sha256', 'sim-irn-'.$order->getKey()),
                'payload' => [
                    'note' => 'IRP not called. GSTIN remains owner-provided (F-009).',
                    'order_number' => $order->order_number,
                    'total' => (string) $order->total_amount,
                ],
            ],
        );
    }
}
