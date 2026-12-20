<?php

namespace App\Services\Reporting;

use App\Models\BiReportSchedule;
use App\Models\SavedReport;
use App\Services\Intelligence\MetricRegistry;
use Illuminate\Validation\ValidationException;

class ConsolidatedReportingService
{
    /**
     * @var list<string>
     */
    public const METRICS = MetricRegistry::KEYS;

    public function __construct(private MetricRegistry $metrics) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function save(string $name, string $metric, array $filters = []): SavedReport
    {
        if (! in_array($metric, self::METRICS, true)) {
            throw ValidationException::withMessages(['metric' => 'Metric is not allowed.']);
        }

        return SavedReport::query()->create([
            'name' => $name,
            'metric' => $metric,
            'filters' => $filters,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function run(SavedReport $report): array
    {
        return $this->metrics->get($report->metric, $report->filters ?? []);
    }

    public function exportCsv(SavedReport $report): string
    {
        $payload = $this->run($report);
        $lines = ['metric,key,value'];
        foreach ($this->flatten($payload) as $key => $value) {
            $lines[] = $report->metric.','.$key.','.$value;
        }

        return implode("\n", $lines);
    }

    public function schedule(SavedReport $report, string $cadence = 'daily'): BiReportSchedule
    {
        return BiReportSchedule::query()->create([
            'saved_report_id' => $report->id,
            'cadence' => $cadence,
            'next_run_at' => now()->addDay(),
        ]);
    }

    public function runDue(BiReportSchedule $schedule): BiReportSchedule
    {
        $report = SavedReport::query()->findOrFail($schedule->saved_report_id);
        $this->run($report);
        $schedule->forceFill(['last_run_at' => now(), 'next_run_at' => now()->addDay()])->save();

        return $schedule->fresh() ?? $schedule;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function flatten(array $payload, string $prefix = ''): array
    {
        $out = [];
        foreach ($payload as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                $out = [...$out, ...$this->flatten($value, $path)];
            } else {
                $out[$path] = is_scalar($value) || $value === null ? (string) $value : json_encode($value);
            }
        }

        return $out;
    }
}
