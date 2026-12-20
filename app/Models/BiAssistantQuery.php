<?php

namespace App\Models;

class BiAssistantQuery extends AbstractModel
{
    protected $fillable = ['tenant_id', 'user_id', 'question', 'answer', 'blocked'];

    protected function casts(): array
    {
        return [
            'answer' => 'array',
            'blocked' => 'boolean',
        ];
    }
}
