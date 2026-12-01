<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'email_verified_at', 'password', 'role', 'google_id', 'avatar', 'phone', 'customer_type', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin || $this->role?->value === 'admin';
    }

    public function isEditor(): bool
    {
        return in_array($this->role?->value ?? (string) $this->role, ['admin', 'editor'], true);
    }

    public function isViewer(): bool
    {
        return in_array($this->role?->value ?? (string) $this->role, ['admin', 'editor', 'viewer'], true);
    }

    public function isCustomer(): bool
    {
        return $this->role === UserRole::Customer || $this->role?->value === 'customer';
    }

    public function canEditContent(): bool
    {
        return $this->isEditor();
    }

    public function canManageUsers(): bool
    {
        return $this->isAdmin();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function customerLead(): HasOne
    {
        return $this->hasOne(CustomerLead::class);
    }
}
