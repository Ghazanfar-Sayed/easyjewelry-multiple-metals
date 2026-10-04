<?php

namespace App\Models;

use App\Support\LegacyAccess;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Authenticatable user backed by the legacy `tbl_user` table.
 *
 * Columns: userid, username, useremail, password (bcrypt, compatible with
 * password_hash()), branch (0 = all branches), role (1 admin, 2 salesman,
 * 3 shopify), last_activity, ipv4, info, notes, color, deleted, dppicid,
 * remember_token.
 */
class User extends Authenticatable implements FilamentUser, HasAvatar, HasName
{
    use Notifiable;

    protected $table = 'tbl_user';

    protected $primaryKey = 'userid';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    public function getEmailForPasswordReset(): string
    {
        return (string) $this->useremail;
    }

    public function isAdmin(): bool
    {
        return (int) $this->role === 1;
    }

    public function isSalesman(): bool
    {
        return (int) $this->role === 2;
    }

    public function isShopifyUser(): bool
    {
        return (int) $this->role === 3;
    }

    /** Role permission check ("invoice.print", see App\Support\Permissions); admins have them all. */
    public function hasPermission(string|array $permissions): bool
    {
        return LegacyAccess::can($permissions, $this);
    }

    /** 0 means the user can see every branch. */
    public function seesAllBranches(): bool
    {
        return (int) $this->branch === 0;
    }

    public function role()
    {
        return $this->belongsTo(Role::class, 'role', 'id');
    }

    public function branchModel()
    {
        return $this->belongsTo(Branch::class, 'branch', 'id');
    }

    // ---- Filament panel integration ----

    public function canAccessPanel(Panel $panel): bool
    {
        return (int) $this->deleted === 0;
    }

    public function getFilamentName(): string
    {
        return (string) $this->username;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return fetchdp($this->userid);
    }
}
