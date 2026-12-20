<?php

namespace App\Services\Crm;

use App\Enums\OrderStatus;
use App\Models\CustomerCrmProfile;
use App\Models\MarketingDispatch;
use App\Models\Order;
use App\Models\VisitFeedback;

class CrmAnalyticsService
{
    /**
     * @return array{clv: string, churn_risk: int, nps_average: string|null, dispatches: int}
     */
    public function snapshot(): array
    {
        $orders = Order::query()->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value]);
        $captured = (string) ($orders->sum('total_amount') ?: '0');
        $refunded = (string) ($orders->sum('refunded_amount') ?: '0');
        $clv = bcsub($captured, $refunded, 2);

        return [
            'clv' => $clv,
            'churn_risk' => CustomerCrmProfile::query()->where('rfm_segment', 'lapsed')->count(),
            'nps_average' => VisitFeedback::query()->avg('nps') !== null
                ? number_format((float) VisitFeedback::query()->avg('nps'), 2, '.', '')
                : null,
            'dispatches' => MarketingDispatch::query()->count(),
        ];
    }
}
