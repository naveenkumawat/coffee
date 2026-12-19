<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

abstract class AbstractModel extends Model
{
    use Concerns\BelongsToTenant;

    public function getId(): mixed
    {
        return $this->getKey();
    }
}
