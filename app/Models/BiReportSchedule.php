<?php

namespace App\Models;

class BiReportSchedule extends AbstractModel
{
    protected $fillable = ['tenant_id', 'saved_report_id', 'cadence', 'next_run_at', 'last_run_at'];

    protected function casts(): array
    {
        return [
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
        ];
    }
}
