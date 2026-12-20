<?php

namespace App\Models;

class CatalogPush extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'catalog_version_id', 'outlet_id', 'status', 'conflict_note',
    ];
}
