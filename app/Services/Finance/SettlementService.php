<?php

namespace App\Services\Finance;

use App\Models\AggregatorOrder;
use App\Models\PaymentAttempt;
use App\Models\SettlementBatch;
use App\Models\SettlementLine;
use Illuminate\Support\Facades\DB;

class SettlementService
{
    /**
     * @param  list<array{reference_type: string, reference_id: int, amount: string, fee_amount?: string}>  $lines
     */
    public function reconcile(string $source, string $batchRef, string $reportedTotal, array $lines): SettlementBatch
    {
        return DB::transaction(function () use ($source, $batchRef, $reportedTotal, $lines): SettlementBatch {
            $existing = SettlementBatch::query()
                ->where('source', $source)
                ->where('batch_ref', $batchRef)
                ->first();
            if ($existing !== null) {
                return $existing;
            }

            $matched = '0.00';
            $batch = SettlementBatch::query()->create([
                'source' => $source,
                'batch_ref' => $batchRef,
                'reported_total' => number_format((float) $reportedTotal, 2, '.', ''),
                'matched_total' => '0.00',
                'status' => 'open',
            ]);

            foreach ($lines as $line) {
                $amount = number_format((float) $line['amount'], 2, '.', '');
                $fee = number_format((float) ($line['fee_amount'] ?? '0'), 2, '.', '');
                $ok = $this->exists($line['reference_type'], (int) $line['reference_id']);
                SettlementLine::query()->create([
                    'settlement_batch_id' => $batch->getKey(),
                    'reference_type' => $line['reference_type'],
                    'reference_id' => $line['reference_id'],
                    'amount' => $amount,
                    'fee_amount' => $fee,
                    'status' => $ok ? 'matched' : 'unmatched',
                ]);
                if ($ok) {
                    $matched = bcadd($matched, $amount, 2);
                }
            }

            $status = bccomp($matched, (string) $batch->reported_total, 2) === 0 ? 'balanced' : 'discrepancy';
            $batch->forceFill(['matched_total' => $matched, 'status' => $status])->save();

            return $batch->fresh() ?? $batch;
        });
    }

    protected function exists(string $type, int $id): bool
    {
        return match ($type) {
            'payment_attempt' => PaymentAttempt::query()->whereKey($id)->exists(),
            'aggregator_order' => AggregatorOrder::query()->whereKey($id)->exists(),
            default => false,
        };
    }
}
