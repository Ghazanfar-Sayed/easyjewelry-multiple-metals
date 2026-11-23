<?php

namespace App\Models;

use App\Support\LegacyAccess;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;

/**
 * Authenticatable user backed by the legacy `tbl_user` table.
 *
 * Columns: userid, username, useremail, password (bcrypt, compatible with
 * password_hash()), branch (0 = all branches), role (1 admin, 2 salesman,
 * 3 shopify), last_activity, ipv4, info, notes, color, deleted, dppicid,
 * remember_token; two-factor (port-era, App\Support\TwoFactor): app_authentication_secret,
 * app_authentication_recovery_codes (both encrypted with APP_KEY), has_email_authentication.
 */
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasAvatar, HasEmailAuthentication, HasName
{
    use Notifiable;

    protected $table = 'tbl_user';

    protected $primaryKey = 'userid';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'];

    protected function casts(): array
    {
        return [
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'has_email_authentication' => 'boolean',
        ];
    }

    public function getEmailForPasswordReset(): string
    {
        return (string) $this->useremail;
    }

    /** tbl_user keeps the address in useremail, not email: where the e-mailed login codes go. */
    public function routeNotificationForMail(): string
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

    // ---- Two-factor authentication (Filament MFA contracts, shared with the Classic login) ----

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return (string) $this->useremail;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }

    public function hasEmailAuthentication(): bool
    {
        return (bool) $this->has_email_authentication;
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        $this->has_email_authentication = $condition;
        $this->save();
    }

    /** An authenticator app or the e-mailed code is switched on. */
    public function hasTwoFactorEnabled(): bool
    {
        return filled($this->app_authentication_secret) || $this->hasEmailAuthentication();
    }

    /** Users of these roles (config legacy.two_factor.required_roles, default admins) must set it up. */
    public function mustUseTwoFactor(): bool
    {
        return in_array((int) $this->role, (array) config('legacy.two_factor.required_roles', []), true);
    }
}
