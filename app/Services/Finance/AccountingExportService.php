<?php

namespace App\Services\Finance;

use App\Models\AccountingExport;
use App\Models\JournalEntry;

class AccountingExportService
{
    public function exportSimulatedTally(): AccountingExport
    {
        $journals = JournalEntry::query()->with('lines')->latest('id')->limit(100)->get();

        return AccountingExport::query()->create([
            'adapter' => 'tally_simulated',
            'status' => 'simulated',
            'payload' => [
                'format' => 'json',
                'note' => 'No live Tally endpoint. Official XML API required for production.',
                'entries' => $journals->map(fn (JournalEntry $entry): array => [
                    'id' => $entry->getKey(),
                    'memo' => $entry->memo,
                    'posted_at' => $entry->posted_at?->toIso8601String(),
                    'lines' => $entry->lines->map->only(['gl_account_id', 'debit', 'credit'])->all(),
                ])->all(),
            ],
        ]);
    }
}
