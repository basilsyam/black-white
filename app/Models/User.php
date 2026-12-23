<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'permissions',
        'session_version',
        'owner_slot',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'permissions' => 'array',
            'permission_version' => 'integer',
            'session_version' => 'integer',
            'decision_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    public function isCustomer(): bool
    {
        return $this->account_type === 'customer';
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function wishlistItems(): HasMany
    {
        return $this->hasMany(CustomerWishlistItem::class);
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CustomerCartItem::class);
    }

    public function customerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_user_id');
    }

    public function recoveryTokens(): HasMany
    {
        return $this->hasMany(CustomerPasswordRecoveryToken::class);
    }

    public function merchantApplications(): HasMany
    {
        return $this->hasMany(MerchantApplication::class);
    }

    public function latestMerchantApplication(): HasOne
    {
        return $this->hasOne(MerchantApplication::class)->latestOfMany('id');
    }

    public function merchantProfileChanges(): HasMany
    {
        return $this->hasMany(MerchantProfileChange::class);
    }

    public function isApprovedMerchant(): bool
    {
        return $this->active
            && in_array($this->account_type, ['merchant', 'customer'], true)
            && $this->merchant_status === 'approved';
    }
}
