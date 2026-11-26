<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Support\PermissionCatalog;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    private ?array $cachedAccessRolePermissions = null;
    /** @use HasFactory<\Database\Factories\UserFactory> */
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
        'role',
        'RosterPersonID',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
            'password' => 'hashed',
        ];
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'superadmin'], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'superadmin';
    }

    public function hasPermission(string $permission): bool
    {
        if (!in_array($permission, PermissionCatalog::keys(), true)) return false;
        if ($this->isSuperAdmin()) return true;
        $overrides = json_decode($this->permission_overrides ?? '{}', true) ?: [];
        if (array_key_exists($permission, $overrides)) return $overrides[$permission] === true;
        if (!$this->access_role_id) return false;
        if ($this->cachedAccessRolePermissions === null) {
            $permissions = DB::table('access_roles')->where('id', $this->access_role_id)->value('permissions');
            $this->cachedAccessRolePermissions = json_decode($permissions ?? '[]', true) ?: [];
        }
        return in_array($permission, $this->cachedAccessRolePermissions, true);
    }
}
