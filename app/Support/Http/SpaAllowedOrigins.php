<?php

namespace App\Support\Http;

final class SpaAllowedOrigins
{
    /**
     * @return list<string>
     */
    public static function cors(?string $appEnv = null): array
    {
        return self::merge(
            (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:4173,http://127.0.0.1:4173'),
            (string) env('CORS_PWA_PREVIEW_ORIGINS', 'http://localhost:4174,http://127.0.0.1:4174'),
            $appEnv ?? (string) env('APP_ENV', 'production'),
        );
    }

    /**
     * @return list<string>
     */
    public static function sanctumStateful(?string $appEnv = null): array
    {
        return self::merge(
            (string) env(
                'SANCTUM_STATEFUL_DOMAINS',
                'localhost,localhost:4173,127.0.0.1,127.0.0.1:4173,::1',
            ),
            (string) env('SANCTUM_PWA_PREVIEW_DOMAINS', 'localhost:4174,127.0.0.1:4174'),
            $appEnv ?? (string) env('APP_ENV', 'production'),
        );
    }

    /**
     * Explicit allow-list only. Wildcards are dropped. Preview origins are merged
     * solely for local and testing — never for production or staging.
     *
     * @return list<string>
     */
    public static function merge(string $primary, string $preview, string $appEnv): array
    {
        $origins = self::split($primary);

        if (in_array($appEnv, ['local', 'testing'], true)) {
            $origins = array_merge($origins, self::split($preview));
        }

        $unique = [];

        foreach ($origins as $origin) {
            if ($origin === '*' || $origin === '') {
                continue;
            }

            $unique[$origin] = $origin;
        }

        return array_values($unique);
    }

    /**
     * @return list<string>
     */
    private static function split(string $value): array
    {
        return array_values(array_filter(array_map(
            static fn (string $part): string => trim($part),
            explode(',', $value),
        )));
    }
}
