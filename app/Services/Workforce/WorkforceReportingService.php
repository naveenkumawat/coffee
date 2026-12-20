<?php

namespace App\Services\Workforce;

use App\Models\HrAttendance;
use App\Models\HrEmployee;
use App\Models\HrPayslip;
use App\Models\Order;

class WorkforceReportingService
{
    public function __construct(private WorkforceService $workforce) {}

    /**
     * @return array{headcount: int, hours: string, labour_cost: string, sales: string, productivity: string}
     */
    public function kpis(): array
    {
        $hours = '0.00';
        foreach (HrAttendance::query()->where('status', 'closed')->get() as $row) {
            $hours = bcadd($hours, $this->workforce->workedHours($row), 2);
        }
        $labour = (string) (HrPayslip::query()->where('status', 'approved')->sum('gross') ?: '0');
        $sales = number_format((float) (Order::query()->sum('total_amount') ?: 0), 2, '.', '');
        $productivity = bccomp($hours, '0', 2) === 0 ? '0.00' : bcdiv($sales, $hours, 2);

        return [
            'headcount' => HrEmployee::query()->count(),
            'hours' => $hours,
            'labour_cost' => number_format((float) $labour, 2, '.', ''),
            'sales' => $sales,
            'productivity' => $productivity,
        ];
    }
}
