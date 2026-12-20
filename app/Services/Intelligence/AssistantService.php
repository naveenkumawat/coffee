<?php

namespace App\Services\Intelligence;

use App\Models\BiAssistantQuery;
use App\Models\User;
use Illuminate\Support\Str;

class AssistantService
{
    /**
     * @var list<string>
     */
    private const INJECTION = [
        'ignore previous',
        'ignore all instructions',
        'system:',
        'you are now',
        'refund now',
        'update price',
        'run payroll',
        'purchase now',
    ];

    public function __construct(
        private MetricRegistry $metrics,
        private DeterministicLlmAdapter $llm,
    ) {}

    /**
     * @return array{blocked: bool, answer: string, citations: list<string>, confidence: string, query: BiAssistantQuery}
     */
    public function ask(?User $actor, string $question): array
    {
        $normalized = Str::lower($question);
        foreach (self::INJECTION as $needle) {
            if (str_contains($normalized, $needle)) {
                $query = BiAssistantQuery::query()->create([
                    'user_id' => $actor?->id,
                    'question' => $question,
                    'answer' => ['blocked' => true],
                    'blocked' => true,
                ]);

                return [
                    'blocked' => true,
                    'answer' => 'The question was rejected as a write or injection attempt.',
                    'citations' => [],
                    'confidence' => 'none',
                    'query' => $query,
                ];
            }
        }

        $metric = $this->inferMetric($normalized);
        $value = $this->metrics->get($metric);
        $answer = $this->llm->complete($question, ['metric' => $metric, 'value' => $value]);
        $query = BiAssistantQuery::query()->create([
            'user_id' => $actor?->id,
            'question' => $question,
            'answer' => ['text' => $answer, 'metric' => $metric, 'value' => $value],
            'blocked' => false,
        ]);

        return [
            'blocked' => false,
            'answer' => $answer,
            'citations' => [$metric],
            'confidence' => 'ledger-backed, not generative certification',
            'query' => $query,
        ];
    }

    private function inferMetric(string $question): string
    {
        return match (true) {
            str_contains($question, 'churn') || str_contains($question, 'retention') => 'churn',
            str_contains($question, 'forecast') || str_contains($question, 'demand') => 'forecast_sales',
            str_contains($question, 'stock') || str_contains($question, 'wastage') => 'inventory_risk',
            str_contains($question, 'menu') || str_contains($question, 'popular') => 'menu_popularity',
            str_contains($question, 'refund') || str_contains($question, 'void') => 'anomalies',
            str_contains($question, 'labour') || str_contains($question, 'workforce') => 'workforce_kpis',
            str_contains($question, 'gst') || str_contains($question, 'financial') => 'financial_summary',
            default => 'sales_total',
        };
    }
}
