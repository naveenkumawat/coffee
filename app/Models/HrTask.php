<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class HrTask extends AbstractModel
{
    protected $fillable = ['tenant_id', 'outlet_id', 'name', 'cadence'];

    public function items(): HasMany
    {
        return $this->hasMany(HrTaskItem::class, 'hr_task_id');
    }
}
