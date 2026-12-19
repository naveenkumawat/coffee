<?php

namespace App\Http\Requests\Tenant;

use App\Http\Requests\AbstractRequest;

class OnboardTenantRequest extends AbstractRequest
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
            'currency' => ['nullable', 'string', 'size:3'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'owner_password' => ['required', 'string', 'min:8'],
            'outlet_name' => ['nullable', 'string', 'max:120'],
        ];
    }
}
