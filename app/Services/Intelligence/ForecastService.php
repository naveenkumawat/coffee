<?php

namespace App\Services\Intelligence;

use App\Enums\OrderStatus;
use App\Models\BiForecast;
use App\Models\Order;
use Illuminate\Support\Carbon;

class ForecastService
{
    /**
     * Naive seasonal (day-of-week mean) forecast. Not a paid model.
     *
     * @return array{forecast: BiForecast, holdout: array<string, mixed>}
     */
    public function run(?int $holdoutDays = 3): array
    {
        $daily = Order::query()
            ->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Rejected->value])
            ->selectRaw('order_date, SUM(total_amount) as sales, COUNT(*) as orders')
            ->groupBy('order_date')
            ->orderBy('order_date')
            ->get();

        $rows = $daily->map(fn ($row): array => [
            'date' => (string) $row->order_date,
            'sales' => number_format((float) $row->sales, 2, '.', ''),
            'dow' => Carbon::parse((string) $row->order_date)->dayOfWeek,
        ])->all();

        $holdoutN = min($holdoutDays, max(count($rows) - 1, 0));
        $train = array_slice($rows, 0, count($rows) - $holdoutN);
        $holdout = array_slice($rows, count($rows) - $holdoutN);
        $byDow = [];
        foreach ($train as $row) {
            $byDow[$row['dow']][] = $row['sales'];
        }
        $errors = [];
        $predictions = [];
        foreach ($holdout as $row) {
            $bucket = $byDow[$row['dow']] ?? array_column($train, 'sales');
            $pred = $bucket === [] ? '0.00' : $this->mean($bucket);
            $predictions[] = ['date' => $row['date'], 'actual' => $row['sales'], 'predicted' => $pred];
            $errors[] = abs((float) $row['sales'] - (float) $pred);
        }
        $n = count($errors);
        $mae = $n === 0 ? null : number_format(array_sum($errors) / $n, 2, '.', '');
        $mape = $n === 0 ? null : number_format(
            array_sum(array_map(function (array $p): float {
                $actual = (float) $p['actual'];

                return $actual <= 0.0 ? 0.0 : abs($actual - (float) $p['predicted']) / $actual * 100;
            }, $predictions)) / max($n, 1),
            2,
            '.',
        );
        $holdoutPayload = [
            'sample_size' => count($rows),
            'holdout_days' => $n,
            'mae' => $mae,
            'mape_percent' => $mape,
            'points' => $predictions,
            'limitations' => 'Day-of-week mean on tenant orders only. Small samples and synthetic history are not production demand certification.',
        ];

        $forecast = BiForecast::query()->create([
            'metric' => 'sales',
            'series' => $rows,
            'holdout' => $holdoutPayload,
        ]);

        return ['forecast' => $forecast, 'holdout' => $holdoutPayload];
    }

    public function latest(): ?BiForecast
    {
        return BiForecast::query()->latest('id')->first();
    }

    /**
     * @param  list<string>  $values
     */
    private function mean(array $values): string
    {
        $sum = '0.00';
        foreach ($values as $value) {
            $sum = bcadd($sum, (string) $value, 2);
        }

        return bcdiv($sum, (string) count($values), 2);
    }
}
