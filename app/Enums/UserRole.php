<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Accounts = 'accounts';
    case Sales = 'sales';
    case Editor = 'editor';
    case Viewer = 'viewer';
    case Customer = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Accounts => 'Accounts / Accountant',
            self::Sales => 'Sales / Sales Executive',
            self::Editor => 'Editor',
            self::Viewer => 'Viewer (Read-Only)',
            self::Customer => 'Customer',
        };
    }

    /**
     * Internal staff roles eligible for Team & Roles management and Admin Panel login.
     *
     * @return array<int, self>
     */
    public static function staffRoles(): array
    {
        return [
            self::Admin,
            self::Accounts,
            self::Sales,
            self::Editor,
            self::Viewer,
        ];
    }

    public function canEditContent(): bool
    {
        return in_array($this, [self::Admin, self::Editor], true);
    }

    public function canManageUsers(): bool
    {
        return $this === self::Admin;
    }
}
