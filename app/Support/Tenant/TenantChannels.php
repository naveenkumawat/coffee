<?php

namespace App\Support\Tenant;

class TenantChannels
{
    /**
     * @param  list<string>  $channels
     * @return list<string>
     */
    public static function expand(array $channels): array
    {
        $context = app(TenantContext::class);
        $tenantId = $context->id() ?? $context->defaultId();
        $expanded = [];

        foreach ($channels as $channel) {
            if (str_starts_with($channel, 'role.') || $channel === 'ops') {
                $expanded[] = 'tenant.'.$tenantId.'.'.$channel;

                if ($tenantId === $context->defaultId()) {
                    $expanded[] = $channel;
                }

                continue;
            }

            $expanded[] = $channel;
        }

        return array_values(array_unique($expanded));
    }
}
