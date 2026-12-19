<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'role' => UserRole::Customer,
            'is_active' => true,
            'cash_takeaway_allowed' => false,
            'ordering_blocked' => false,
            'ordering_blocked_at' => null,
            'ordering_blocked_reason' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function owner(): static
    {
        return $this->state(fn () => ['role' => UserRole::Owner]);
    }

    public function manager(): static
    {
        return $this->state(fn () => ['role' => UserRole::Manager]);
    }

    public function barista(): static
    {
        return $this->state(fn () => ['role' => UserRole::Barista]);
    }

    public function operator(): static
    {
        return $this->state(fn () => ['role' => UserRole::Operator]);
    }

    public function chef(): static
    {
        return $this->state(fn () => ['role' => UserRole::Chef]);
    }

    public function waiter(): static
    {
        return $this->state(fn () => ['role' => UserRole::Waiter]);
    }

    public function cashier(): static
    {
        return $this->state(fn () => ['role' => UserRole::Cashier]);
    }

    public function customer(): static
    {
        return $this->state(fn () => ['role' => UserRole::Customer]);
    }

    public function cashTakeawayAllowed(): static
    {
        return $this->state(fn () => ['cash_takeaway_allowed' => true]);
    }

    public function orderingBlocked(?string $reason = 'Demo block reason'): static
    {
        return $this->state(fn () => [
            'ordering_blocked' => true,
            'ordering_blocked_at' => now(),
            'ordering_blocked_reason' => $reason,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
