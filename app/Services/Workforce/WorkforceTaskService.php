<?php

namespace App\Services\Workforce;

use App\Models\HrTask;
use App\Models\HrTaskItem;

class WorkforceTaskService
{
    /**
     * @param  list<string>  $items
     */
    public function create(string $name, array $items, string $cadence = 'daily', ?int $outletId = null): HrTask
    {
        $task = HrTask::query()->create([
            'name' => $name,
            'cadence' => $cadence,
            'outlet_id' => $outletId,
        ]);
        foreach ($items as $label) {
            HrTaskItem::query()->create([
                'hr_task_id' => $task->id,
                'label' => $label,
                'done' => false,
            ]);
        }

        return $task;
    }

    public function completeItem(HrTaskItem $item): HrTaskItem
    {
        $item->forceFill(['done' => true])->save();

        return $item->fresh() ?? $item;
    }

    /**
     * @return array{name: string, done: int, total: int}
     */
    public function progress(HrTask $task): array
    {
        $items = HrTaskItem::query()->where('hr_task_id', $task->id)->get();

        return [
            'name' => $task->name,
            'done' => $items->where('done', true)->count(),
            'total' => $items->count(),
        ];
    }
}
