<?php

namespace App\Services\Intelligence;

use App\Services\Crm\CrmAnalyticsService;
use App\Services\Reporting\FinancialReportingServiceInterface;
use App\Services\Tenant\HeadOfficeService;
use App\Services\Workforce\WorkforceReportingService;
use Illuminate\Validation\ValidationException;

class MetricRegistry
{
    /**
     * @var list<string>
     */
    public const KEYS = [
        'sales_total',
        'outlet_comparison',
        'financial_summary',
        'crm_snapshot',
        'workforce_kpis',
        'menu_popularity',
        'anomalies',
        'inventory_risk',
        'forecast_sales',
        'churn',
    ];

    public function __construct(
        private HeadOfficeService $headOffice,
        private FinancialReportingServiceInterface $finance,
        private CrmAnalyticsService $crm,
        private WorkforceReportingService $workforce,
        private InsightService $insights,
        private ForecastService $forecasts,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function get(string $key, array $filters = []): array
    {
        if (! in_array($key, self::KEYS, true)) {
            throw ValidationException::withMessages(['metric' => 'Metric is not in the registry.']);
        }

        return match ($key) {
            'sales_total' => [
                'sales' => $this->headOffice->kpis()['sales'],
                'orders' => $this->headOffice->kpis()['orders'],
            ],
            'outlet_comparison' => ['by_outlet' => $this->headOffice->kpis()['by_outlet']],
            'financial_summary' => $this->finance->buildAdminReport($filters)['summary'],
            'crm_snapshot', 'churn' => $this->crm->snapshot(),
            'workforce_kpis' => $this->workforce->kpis(),
            'menu_popularity' => $this->insights->menu(),
            'anomalies' => $this->insights->anomalies(),
            'inventory_risk' => $this->insights->inventory(),
            'forecast_sales' => $this->forecasts->latest()?->holdout ?? $this->forecasts->run()['holdout'],
        };
    }
}
