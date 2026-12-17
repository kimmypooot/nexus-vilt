<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** The existing FO Nexus `user` table, unchanged. */
class User extends Authenticatable
{
    protected $table = 'user';

    public $timestamps = false;

    protected $hidden = ['password_hash'];

    private ?array $permissionCodes = null;

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    // The legacy table has no remember_token column.
    public function getRememberTokenName(): string
    {
        return '';
    }

    /** Effective (non-expired) permission codes, as Auth::loadPermissions() did. */
    public function permissions(): array
    {
        return $this->permissionCodes ??= \DB::table('user_permission as up')
            ->join('permission as p', 'p.id', '=', 'up.permission_id')
            ->where('up.user_id', $this->id)
            ->where(fn ($q) => $q->whereNull('up.expires_at')->orWhere('up.expires_at', '>', now()))
            ->pluck('p.code')->all();
    }

    public function hasPermission(string $code): bool
    {
        return in_array($code, $this->permissions(), true);
    }
}
