<?php

namespace App\Models;

class HrHoliday extends AbstractModel
{
    protected $fillable = ['tenant_id', 'observed_on', 'name'];

    protected function casts(): array
    {
        return ['observed_on' => 'date'];
    }
}
