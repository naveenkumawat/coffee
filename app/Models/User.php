<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasPermissions;
use App\Models\Concerns\HasRoles;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\CustomerResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'phone', 'role', 'password', 'is_active', 'cash_takeaway_allowed', 'last_login_at', 'referral_code', 'referred_by_user_id', 'tenant_id', 'outlet_id', 'custom_role_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use BelongsToTenant;
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasPermissions;
    use HasRoles;
    use Notifiable;
    use SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'cash_takeaway_allowed' => 'boolean',
            'ordering_blocked' => 'boolean',
            'ordering_blocked_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function sendPasswordResetNotification($token): void
    {
        if ($this->hasRole(UserRole::Customer)) {
            $this->notify(new CustomerResetPasswordNotification($token));

            return;
        }

        parent::sendPasswordResetNotification($token);
    }

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class, 'customer_id');
    }

    public function favouriteProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_favourites', 'customer_id', 'product_id')
            ->withTimestamps();
    }

    public function productRatings(): HasMany
    {
        return $this->hasMany(ProductRating::class, 'customer_id');
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by_user_id');
    }

    public function referralsMade(): HasMany
    {
        return $this->hasMany(CustomerReferral::class, 'referrer_user_id');
    }

    public function referralAsReferred(): HasOne
    {
        return $this->hasOne(CustomerReferral::class, 'referred_user_id');
    }

    public function rewards(): HasMany
    {
        return $this->hasMany(CustomerReward::class);
    }

    public function outletMemberships(): HasMany
    {
        return $this->hasMany(OutletMembership::class);
    }

    public function loyaltyAccount(): HasOne
    {
        return $this->hasOne(LoyaltyAccount::class, 'customer_id');
    }
}
