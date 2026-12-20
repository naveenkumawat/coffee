<?php

namespace App\Models;

class RecipeStage extends AbstractModel
{
    protected $fillable = [
        'tenant_id', 'recipe_id', 'sort_order', 'name', 'output_ingredient_id', 'expected_yield', 'yield_unit',
    ];
}
