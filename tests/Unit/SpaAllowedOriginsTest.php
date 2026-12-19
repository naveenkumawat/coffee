<?php

namespace Tests\Unit;

use App\Support\Http\SpaAllowedOrigins;
use PHPUnit\Framework\TestCase;

class SpaAllowedOriginsTest extends TestCase
{
    public function test_local_and_testing_merge_explicit_preview_origins_and_drop_wildcards(): void
    {
        $origins = SpaAllowedOrigins::merge(
            'http://localhost:4173,*',
            'http://localhost:4174,http://127.0.0.1:4174',
            'local',
        );

        $this->assertSame(
            [
                'http://localhost:4173',
                'http://localhost:4174',
                'http://127.0.0.1:4174',
            ],
            $origins,
        );
        $this->assertNotContains('*', $origins);
    }

    public function test_production_and_staging_do_not_merge_preview_origins(): void
    {
        foreach (['production', 'staging'] as $env) {
            $origins = SpaAllowedOrigins::merge(
                'https://app.example.com',
                'http://localhost:4174',
                $env,
            );

            $this->assertSame(['https://app.example.com'], $origins);
            $this->assertNotContains('http://localhost:4174', $origins);
            $this->assertNotContains('*', $origins);
        }
    }
}
