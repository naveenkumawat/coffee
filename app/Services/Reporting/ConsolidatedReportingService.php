<?php

namespace App\Services\Reporting;

use App\Models\SavedReport;
use App\Services\Tenant\HeadOfficeService;
use Illuminate\Validation\ValidationException;

class ConsolidatedReportingService
{
    /**
     * @var list<string>
     */
    public const METRICS = ['outlet_comparison', 'sales_total'];

    public function __construct(private HeadOfficeService $headOffice) {}

    public function save(string $name, string $metric): SavedReport
    {
        if (! in_array($metric, self::METRICS, true)) {
            throw ValidationException::withMessages(['metric' => 'Metric is not allowed.']);
        }

        return SavedReport::query()->create([
            'name' => $name,
            'metric' => $metric,
            'filters' => [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function run(SavedReport $report): array
    {
        $kpis = $this->headOffice->kpis();

        return match ($report->metric) {
            'sales_total' => ['sales' => $kpis['sales'], 'orders' => $kpis['orders']],
            default => ['by_outlet' => $kpis['by_outlet']],
        };
    }
}
