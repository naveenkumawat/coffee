<?php

namespace App\Services\Tenant;

use App\Enums\OrderStatus;
use App\Models\CatalogPush;
use App\Models\Order;
use App\Models\Outlet;
use App\Services\Menu\CatalogPushService;

class HeadOfficeService
{
    public function __construct(private CatalogPushService $catalog) {}

    /**
     * @return array{outlets: int, orders: int, sales: string, by_outlet: list<array{outlet_id: int, name: string, sales: string, orders: int}>}
     */
    public function kpis(): array
    {
        $outlets = Outlet::query()->orderBy('id')->get();
        $byOutlet = [];
        $sales = '0.00';
        $orders = 0;

        foreach ($outlets as $outlet) {
            $query = Order::query()
                ->where('outlet_id', $outlet->getKey())
                ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value]);
            $count = $query->count();
            $amount = number_format((float) ($query->sum('total_amount') ?: 0), 2, '.', '');
            $byOutlet[] = [
                'outlet_id' => (int) $outlet->getKey(),
                'name' => $outlet->name,
                'sales' => $amount,
                'orders' => $count,
            ];
            $sales = bcadd($sales, $amount, 2);
            $orders += $count;
        }

        return [
            'outlets' => $outlets->count(),
            'orders' => $orders,
            'sales' => $sales,
            'by_outlet' => $byOutlet,
        ];
    }

    public function publishCatalogToOutlet(Outlet $outlet): CatalogPush
    {
        return $this->catalog->pushToOutlet($this->catalog->publish(), $outlet);
    }
}
