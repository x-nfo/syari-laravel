<?php

namespace App\Models;

use App\Enums\PermissionName;
use App\Enums\SystemRole;
use App\Enums\UserRole;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property UserRole $role
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string $email
 * @property string|null $phone
 * @property string|null $rajaongkir_destination_id
 * @property string $locale
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property bool $has_password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $vendure_user_id
 * @property string|null $vendure_customer_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'name',
    'first_name',
    'last_name',
    'email',
    'phone',
    'rajaongkir_destination_id',
    'locale',
    'password',
])]
#[Hidden([
    'password',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'remember_token',
    'vendure_user_id',
    'vendure_customer_id',
])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected string $guard_name = 'web';

    /** @var array<string, mixed> */
    protected $attributes = [
        'role' => 'customer',
        'has_password' => true,
        'locale' => 'id',
    ];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isSuperAdmin() || $this->hasPermission(PermissionName::PanelAccess);
    }

    public function isSuperAdmin(): bool
    {
        if ($this->hasRole(SystemRole::SuperAdmin->value)) {
            return true;
        }

        // Backwards compatibility for legacy admin accounts created prior to RBAC role assignment
        $hasAssignedRoles = $this->relationLoaded('roles')
            ? $this->roles->isNotEmpty()
            : $this->roles()->exists();

        return $this->role === UserRole::Admin && ! $hasAssignedRoles;
    }

    public function isAdmin(): bool
    {
        return $this->isSuperAdmin() || $this->hasPermission(PermissionName::PanelAccess);
    }

    public function hasPermission(PermissionName|string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $permissionName = $permission instanceof PermissionName ? $permission->value : $permission;

        return $this->checkPermissionTo($permissionName);
    }

    /**
     * A customer is a storefront buyer without staff panel access.
     * Staff accounts are promoted to {@see UserRole::Admin} by the RBAC service.
     */
    public function isCustomer(): bool
    {
        return ! $this->isAdmin();
    }

    public function isStaff(): bool
    {
        return $this->isAdmin();
    }

    /**
     * Limit the query to storefront buyer accounts (no panel/staff access).
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeCustomers(Builder $query): Builder
    {
        return $query->where('role', UserRole::Customer->value);
    }

    /**
     * Limit the query to staff accounts that can access the admin panel.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeStaff(Builder $query): Builder
    {
        return $query->where('role', UserRole::Admin->value);
    }

    /**
     * @return HasMany<Address, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class, 'user_id');
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id');
    }

    /**
     * @return HasMany<WishlistItem, $this>
     */
    public function wishlistItems(): HasMany
    {
        return $this->hasMany(WishlistItem::class, 'user_id');
    }

    /**
     * @return HasMany<ProductReview, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class, 'user_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'has_password' => 'boolean',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
