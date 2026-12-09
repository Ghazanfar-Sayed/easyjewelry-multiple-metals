<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Support\TrustedDeviceChallenge;
use App\Models\User;
use App\Support\TwoFactor;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use SensitiveParameter;

/**
 * Panel login against the legacy tbl_user table (useremail / password).
 * E-mail is lower-cased before lookup, exactly like the legacy index.php.
 *
 * Two-factor (App\Support\TwoFactor): after the password Filament asks for the code of the
 * user's method; a remembered browser skips it (TrustedDeviceChallenge) and the code step has a
 * "Remember this device" box, like the Classic /twofactor page.
 */
class Login extends BaseLogin
{
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Email')
            ->email()
            ->required()
            ->autocomplete()
            ->autofocus();
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label(__('filament-panels::auth/pages/login.form.password.label'))
            ->hint(filament()->hasPasswordReset() ? new HtmlString(Blade::render('<x-filament::link :href="filament()->getRequestPasswordResetUrl()" tabindex="-1"> {{ __(\'filament-panels::auth/pages/login.actions.request_password_reset.label\') }}</x-filament::link>')) : null)
            ->password()
            ->revealable(false)
            ->autocomplete('current-password')
            ->required();
    }

    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            'useremail' => strtolower(trim((string) $data['email'])),
            'password' => $data['password'],
        ];
    }

    protected function getMultiFactorChallenge(): MultiFactorChallenge
    {
        return TrustedDeviceChallenge::make();
    }

    public function defaultMultiFactorChallengeForm(Schema $schema): Schema
    {
        $schema = parent::defaultMultiFactorChallengeForm($schema);

        return $schema->components(function (): array {
            $user = $this->getUserUndertakingMultiFactorAuthentication();

            if (! $user) {
                return [];
            }

            return [
                ...array_filter([$this->getMultiFactorProviderFormComponent()]),
                ...$this->getMultiFactorChallenge()->getChallengeSchemaComponents($user),
                Checkbox::make('trustDevice')
                    ->label('Remember this device for '.self::trustedDays().' days'),
            ];
        });
    }

    public function authenticate(): ?LoginResponse
    {
        // Read before the parent runs: it only knows whether the code step was shown.
        $answeredChallenge = filled($this->userUndertakingMultiFactorAuthentication);
        $trustDevice = (bool) ($this->data['multiFactor']['trustDevice'] ?? false);

        $response = parent::authenticate();

        $user = Filament::auth()->user();

        if ($response && $answeredChallenge && $trustDevice && $user instanceof User) {
            TwoFactor::trustDevice($user, request());
        }

        return $response;
    }

    private static function trustedDays(): int
    {
        return max(1, (int) config('legacy.two_factor.trusted_days', 30));
    }
}
