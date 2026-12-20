<?php

namespace App\Services\Reporting;

use App\Services\Intelligence\MetricRegistry;

class NamedReportCatalog
{
    /**
     * First-party named reports. Not a copy of competitor 80+ titles.
     *
     * @return array<string, array{title: string, metric: string}>
     */
    public static function all(): array
    {
        return [
            'R-SALES-01' => ['title' => 'Sales total', 'metric' => 'sales_total'],
            'R-SALES-02' => ['title' => 'Outlet comparison', 'metric' => 'outlet_comparison'],
            'R-FIN-01' => ['title' => 'Financial summary', 'metric' => 'financial_summary'],
            'R-FIN-02' => ['title' => 'Refund and discount anomalies', 'metric' => 'anomalies'],
            'R-CRM-01' => ['title' => 'CRM snapshot', 'metric' => 'crm_snapshot'],
            'R-CRM-02' => ['title' => 'Churn risk', 'metric' => 'churn'],
            'R-HR-01' => ['title' => 'Workforce KPIs', 'metric' => 'workforce_kpis'],
            'R-MENU-01' => ['title' => 'Menu popularity', 'metric' => 'menu_popularity'],
            'R-INV-01' => ['title' => 'Inventory risk', 'metric' => 'inventory_risk'],
            'R-FCST-01' => ['title' => 'Sales forecast holdout', 'metric' => 'forecast_sales'],
        ];
    }

    public function metricFor(string $code): string
    {
        $row = self::all()[$code] ?? null;
        if ($row === null || ! in_array($row['metric'], MetricRegistry::KEYS, true)) {
            throw new \InvalidArgumentException('Unknown report code.');
        }

        return $row['metric'];
    }
}
