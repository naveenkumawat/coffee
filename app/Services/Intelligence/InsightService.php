<?php

namespace App\Services\Intelligence;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\BiAlert;
use App\Models\HrEmployee;
use App\Models\InventoryLot;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Recommendation\RecommendationServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InsightService
{
    public function __construct(private RecommendationServiceInterface $recommendations) {}

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function menu(): array
    {
        $rows = OrderItem::query()
            ->select('product_name', DB::raw('SUM(quantity) as qty'), DB::raw('SUM(line_subtotal) as revenue'))
            ->groupBy('product_name')
            ->orderByDesc('qty')
            ->limit(20)
            ->get();

        return [
            'items' => $rows->map(fn ($row): array => [
                'product' => $row->product_name,
                'qty' => (int) $row->qty,
                'revenue' => number_format((float) $row->revenue, 2, '.', ''),
            ])->all(),
        ];
    }

    /**
     * @return array{expiring: int, depleted: int, recommendations: list<array<string, mixed>>}
     */
    public function inventory(): array
    {
        $expiring = InventoryLot::query()
            ->whereNotNull('expires_on')
            ->whereDate('expires_on', '<=', now()->addDays(7))
            ->where('remaining_base_qty', '>', 0)
            ->count();
        $depleted = InventoryLot::query()->where('remaining_base_qty', '<=', 0)->count();

        return [
            'expiring' => $expiring,
            'depleted' => $depleted,
            'recommendations' => $depleted > 0 || $expiring > 0
                ? [['action' => 'review_procurement', 'requires_approval' => true, 'auto_purchase' => false]]
                : [],
        ];
    }

    /**
     * @return array{refunds: string, discounts: string, voids: int, cash: string, flags: list<string>}
     */
    public function anomalies(): array
    {
        $orders = Order::query();
        $refunds = number_format((float) ($orders->sum('refunded_amount') ?: 0), 2, '.', '');
        $discounts = number_format((float) (Order::query()->sum('discount_total') ?: 0), 2, '.', '');
        $voids = Order::query()->where('status', OrderStatus::Cancelled->value)->count();
        $cash = number_format((float) (Order::query()->where('payment_method', PaymentMethod::Cash)->sum('total_amount') ?: 0), 2, '.', '');
        $flags = [];
        if (bccomp($refunds, '50.00', 2) > 0) {
            $flags[] = 'refund_velocity';
        }
        if (bccomp($discounts, '50.00', 2) > 0) {
            $flags[] = 'discount_spike';
        }

        return compact('refunds', 'discounts', 'voids', 'cash', 'flags');
    }

    /**
     * @return array<string, mixed>
     */
    public function posUpsell(): array
    {
        return $this->recommendations->recommend(['context' => 'menu', 'limit' => 4]);
    }

    /**
     * @return array{suggested_headcount: int, hours: string, requires_approval: true}
     */
    public function workforcePlan(): array
    {
        $sales = number_format((float) (Order::query()->sum('total_amount') ?: 0), 2, '.', '');
        $suggested = max(1, (int) ceil(((float) $sales) / 500));

        return [
            'suggested_headcount' => $suggested,
            'actual_headcount' => HrEmployee::query()->count(),
            'hours' => 'n/a',
            'requires_approval' => true,
        ];
    }

    public function dailySummary(): BiAlert
    {
        $sales = number_format((float) (
            Order::query()->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value])->sum('total_amount') ?: 0
        ), 2, '.', '');

        return BiAlert::query()->create([
            'kind' => 'daily_summary',
            'severity' => 'info',
            'title' => 'Daily business summary',
            'payload' => [
                'sales' => $sales,
                'anomalies' => $this->anomalies(),
                'inventory' => $this->inventory(),
            ],
            'status' => 'pending_approval',
        ]);
    }

    public function acknowledge(BiAlert $alert): BiAlert
    {
        $alert->forceFill(['status' => 'acknowledged'])->save();

        return $alert->fresh() ?? $alert;
    }

    public function executeRecommendation(BiAlert $alert): never
    {
        throw ValidationException::withMessages([
            'action' => 'Recommendations never auto-purchase, refund, reprice, or change payroll.',
        ]);
    }
}
