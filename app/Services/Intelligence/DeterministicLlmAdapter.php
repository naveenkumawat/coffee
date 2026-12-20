<?php

namespace App\Services\Intelligence;

class DeterministicLlmAdapter
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function complete(string $question, array $context): string
    {
        $metric = $context['metric'] ?? 'unknown';
        $value = json_encode($context['value'] ?? [], JSON_THROW_ON_ERROR);

        return "Read-only answer from metric {$metric}: {$value}. Confidence is limited to ledger-backed totals. No writes were performed.";
    }
}
