<?php

namespace App\Services\Finance;

use App\Models\Expense;
use App\Models\GlAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LedgerService
{
    /**
     * @return array<string, GlAccount>
     */
    public function ensureChart(): array
    {
        $defs = [
            '1000' => ['Cash', 'asset'],
            '1100' => ['Receivables', 'asset'],
            '2000' => ['Payables', 'liability'],
            '2100' => ['Tax payable', 'liability'],
            '4000' => ['Sales', 'income'],
            '5000' => ['COGS', 'expense'],
            '5100' => ['Opex', 'expense'],
            '5200' => ['Wages', 'expense'],
            '2200' => ['Payroll payable', 'liability'],
        ];

        $accounts = [];
        foreach ($defs as $code => [$name, $type]) {
            $accounts[$code] = GlAccount::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'type' => $type],
            );
        }

        return $accounts;
    }

    /**
     * @param  list<array{code: string, debit?: string, credit?: string}>  $lines
     */
    public function post(string $memo, array $lines, string $idempotencyKey): JournalEntry
    {
        $existing = JournalEntry::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return $existing;
        }

        $accounts = $this->ensureChart();
        $debits = '0.00';
        $credits = '0.00';
        foreach ($lines as $line) {
            $debits = bcadd($debits, number_format((float) ($line['debit'] ?? '0'), 2, '.', ''), 2);
            $credits = bcadd($credits, number_format((float) ($line['credit'] ?? '0'), 2, '.', ''), 2);
        }

        if (bccomp($debits, $credits, 2) !== 0) {
            throw ValidationException::withMessages(['journal' => 'Journal is not balanced.']);
        }

        return DB::transaction(function () use ($memo, $lines, $idempotencyKey, $accounts): JournalEntry {
            $entry = JournalEntry::query()->create([
                'memo' => $memo,
                'idempotency_key' => $idempotencyKey,
                'posted_at' => now(),
            ]);

            foreach ($lines as $line) {
                JournalLine::query()->create([
                    'journal_entry_id' => $entry->getKey(),
                    'gl_account_id' => $accounts[$line['code']]->getKey(),
                    'debit' => number_format((float) ($line['debit'] ?? '0'), 2, '.', ''),
                    'credit' => number_format((float) ($line['credit'] ?? '0'), 2, '.', ''),
                ]);
            }

            return $entry;
        });
    }

    public function recordExpense(string $vendor, string $amount, string $idempotencyKey): Expense
    {
        $entry = $this->post('Expense '.$vendor, [
            ['code' => '5100', 'debit' => $amount],
            ['code' => '2000', 'credit' => $amount],
        ], $idempotencyKey);

        return Expense::query()->firstOrCreate(
            ['journal_entry_id' => $entry->getKey()],
            ['vendor' => $vendor, 'amount' => $amount, 'category' => 'opex'],
        );
    }

    public function recordSale(string $amount, string $tax, string $idempotencyKey): JournalEntry
    {
        $net = bcsub($amount, $tax, 2);

        return $this->post('Sale', [
            ['code' => '1100', 'debit' => $amount],
            ['code' => '4000', 'credit' => $net],
            ['code' => '2100', 'credit' => $tax],
        ], $idempotencyKey);
    }

    /**
     * @return array<string, string>
     */
    public function trialBalance(): array
    {
        $this->ensureChart();
        $out = [];
        foreach (GlAccount::query()->orderBy('code')->get() as $account) {
            $debit = (string) (JournalLine::query()->where('gl_account_id', $account->id)->sum('debit') ?: '0');
            $credit = (string) (JournalLine::query()->where('gl_account_id', $account->id)->sum('credit') ?: '0');
            $out[$account->code] = bcsub(number_format((float) $debit, 2, '.', ''), number_format((float) $credit, 2, '.', ''), 2);
        }

        return $out;
    }
}
