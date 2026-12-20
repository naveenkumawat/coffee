<?php

namespace App\Models;

class CustomerCrmProfile extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'customer_id', 'birthday', 'anniversary_on',
        'rfm_recency_days', 'rfm_frequency', 'rfm_monetary', 'rfm_segment',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'anniversary_on' => 'date',
            'rfm_monetary' => 'decimal:2',
        ];
    }
}
