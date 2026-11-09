<?php

namespace App\Filament\Support;

use App\Models\User;
use App\Support\TwoFactor;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The panel login's two-factor challenge (App\Filament\Pages\Auth\Login): no second step on a
 * browser the user ticked "Remember this device" on (App\Support\TwoFactor::isTrusted()), nor
 * while config legacy.two_factor.enabled is off — the same rules as the Classic login.
 */
class TrustedDeviceChallenge extends MultiFactorChallenge
{
    public function getFirstEnabledProvider(Authenticatable $user): ?MultiFactorAuthenticationProvider
    {
        if (! TwoFactor::enabled() || ($user instanceof User && TwoFactor::isTrusted($user, request()))) {
            return null;
        }

        return parent::getFirstEnabledProvider($user);
    }
}
