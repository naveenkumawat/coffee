<?php

namespace Database\Factories;

use App\Enums\SupportChannel;
use App\Enums\SupportSeverity;
use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
{
    protected $model = SupportTicket::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'tenant_id' => Tenant::factory(),
            'outlet_id' => null,
            'channel' => SupportChannel::Customer,
            'status' => SupportTicketStatus::Open,
            'severity' => SupportSeverity::S3,
            'category' => 'order',
            'subject' => fake()->sentence(6),
            'requester_type' => 'customer',
            'requester_id' => User::factory()->customer(),
            'source' => 'pwa',
        ];
    }
}
