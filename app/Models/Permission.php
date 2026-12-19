<?php

namespace App\Models;

class Permission extends AbstractModel
{
    protected static bool $tenantScoped = false;

    protected $fillable = [
        'key',
        'name',
        'group',
    ];
}
