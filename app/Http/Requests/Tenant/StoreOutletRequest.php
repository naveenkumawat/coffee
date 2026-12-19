<?php

namespace App\Http\Requests\Tenant;

use App\Http\Requests\AbstractRequest;

class StoreOutletRequest extends AbstractRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:120'],
            'timezone' => ['nullable', 'string', 'max:64'],
        ];
    }
}
