<?php

namespace App\Models;

class GlAccount extends AbstractModel
{
    protected $fillable = ['tenant_id', 'code', 'name', 'type'];
}
