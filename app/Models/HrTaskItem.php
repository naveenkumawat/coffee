<?php

namespace App\Models;

class HrTaskItem extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = ['hr_task_id', 'label', 'done'];

    protected function casts(): array
    {
        return ['done' => 'boolean'];
    }
}
