<?php

namespace App\Models;

use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Eloquent model for the legacy `tbl_role` table.
 *
 * Role 1 (Admin) can do everything. Every other role has the permissions stored in
 * tbl_role_permission (App\Support\Permissions); allowedurls holds the legacy pages they open.
 */
class Role extends Model
{
    public const ADMIN = 1;

    /** Ids the legacy code is written around (1 admin, 2 salesman, 3 Shopify): never deleted. */
    public const SYSTEM = [1, 2, 3];

    protected $table = 'tbl_role';

    protected $primaryKey = 'id';

    public $incrementing = true;

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::deleting(function (Role $role) {
            $role->permissions()->delete();
        });
    }

    public function permissions()
    {
        return $this->hasMany(RolePermission::class, 'role_id', 'id');
    }

    public function users()
    {
        return $this->hasMany(User::class, 'role', 'id');
    }

    public function isAdmin(): bool
    {
        return (int) $this->id === self::ADMIN;
    }

    public function isSystem(): bool
    {
        return in_array((int) $this->id, self::SYSTEM, true);
    }

    /**
     * <option>s of the classic user modals (was fetchselectoption('tbl_role', 'id', 'name')): names
     * escaped now that admins type them, and Admin offered to admins only.
     */
    public static function selectOptions(): string
    {
        $output = '';
        foreach (static::query()->when(Legacy::role() !== self::ADMIN, fn ($q) => $q->where('id', '<>', self::ADMIN))->orderBy('id')->get() as $row) {
            $output .= '<option value="'.(int) $row->id.'">'.e($row->name).'</option>';
        }

        return $output;
    }

    /** Only an admin may change an admin account or hand out the Admin role (both UIs). */
    public static function mayManageUser(int|string|null $targetRole): bool
    {
        return Legacy::role() === self::ADMIN || (int) $targetRole !== self::ADMIN;
    }

    /** Why the role cannot be deleted (both UIs), or null when it can. */
    public function deleteBlockedReason(): ?string
    {
        if ($this->isSystem()) {
            return 'Admin, Salesman and Shopify are built-in roles';
        }

        $users = $this->users()->where('deleted', 0)->count();

        return $users > 0 ? 'Assigned to '.$users.' user(s) - give them another role first' : null;
    }

    /** @return array<string> "Everything" for Admin, else Permissions::summary() */
    public function summary(): array
    {
        return $this->isAdmin() ? ['Everything'] : Permissions::summary($this->permissionNames());
    }

    /** @return array<string> */
    public function permissionNames(): array
    {
        return $this->permissions()->pluck('permission')->all();
    }

    public function hasPermissionTo(string $permission): bool
    {
        return $this->isAdmin() || in_array($permission, $this->permissionNames(), true);
    }

    /**
     * Replace the role's permissions and rewrite allowedurls from them (the legacy page checks read
     * that column). Unknown names are dropped. The admin role keeps "all" and no rows.
     *
     * @param  array<string>  $permissions
     */
    public function syncPermissions(array $permissions): void
    {
        if ($this->isAdmin()) {
            return;
        }

        $permissions = array_values(array_unique(array_filter($permissions, fn ($p) => Permissions::exists((string) $p))));

        DB::transaction(function () use ($permissions) {
            $this->permissions()->delete();
            $this->permissions()->createMany(array_map(fn ($p) => ['permission' => $p], $permissions));

            $this->forceFill(['allowedurls' => Permissions::allowedUrlsFor($permissions)])->save();
        });

        LegacyAccess::flush();
    }
}
