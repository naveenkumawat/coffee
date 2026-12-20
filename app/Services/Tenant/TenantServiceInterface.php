<?php

namespace App\Services\Tenant;

use App\Models\Outlet;
use App\Models\Tenant;
use App\Models\User;

interface TenantServiceInterface
{
    /**
     * @param  array{
     *     name: string,
     *     slug?: string|null,
     *     timezone?: string,
     *     currency?: string,
     *     owner_name: string,
     *     owner_email: string,
     *     owner_password: string,
     *     outlet_name?: string
     * }  $payload
     * @return array{tenant: Tenant, outlet: Outlet, owner: User}
     */
    public function onboard(array $payload): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(Tenant $tenant, array $payload): Tenant;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createOutlet(Tenant $tenant, array $payload): Outlet;

    public function suspend(Tenant $tenant): Tenant;

    public function activate(Tenant $tenant): Tenant;
}
