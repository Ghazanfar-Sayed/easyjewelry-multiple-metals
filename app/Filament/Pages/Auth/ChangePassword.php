<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Support\FormGrid;
use App\Models\User;
use App\Support\PasswordPolicy;
use App\Support\TwoFactor;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasMaxWidth;
use Filament\Pages\Concerns\HasTopbar;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * FTA plan F18 in the panel: the forced password change (/admin/change-password). The panel's
 * EnsurePasswordCurrent sends a user here when an administrator gave the password (new user, reset) or
 * it expired (App\Support\PasswordPolicy); nothing else in the panel opens until it is changed.
 *
 * The panel's own twin of Classic /changepassword (Auth\ChangePasswordController, which posts to
 * Modals\ModalchangepasswordController): the same three fields, the same checks in the same order
 * (current password, the two new ones match, the policy), PasswordPolicy::set() and every remembered
 * browser forgotten (TwoFactor::forgetDevices()). A simple page like the login: no sidebar, the user
 * menu (Sign out) in the top bar. Classic keeps its own page.
 */
class ChangePassword extends Page
{
    use HasMaxWidth;
    use HasTopbar;

    protected static ?string $slug = 'change-password';

    protected static ?string $title = 'Change your password';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $layout = 'filament-panels::components.layout.simple';

    protected string $view = 'filament-panels::pages.simple';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        // nothing to change (any more): the panel's home
        if (! PasswordPolicy::mustChange($this->user())) {
            $this->redirect(Filament::getUrl());

            return;
        }

        $this->form->fill();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return PasswordPolicy::reason($this->user());
    }

    public function hasLogo(): bool
    {
        return true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([FormGrid::make([
                TextInput::make('current')
                    ->label('Current password')
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->autocomplete('current-password')
                    ->required(),
                TextInput::make('password')
                    ->label('New password')
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->autocomplete('new-password')
                    ->helperText(fn (): string => PasswordPolicy::describe())
                    ->required(),
                TextInput::make('confirmation')
                    ->label('Confirm new password')
                    ->password()
                    ->revealable(filament()->arePasswordsRevealable())
                    ->autocomplete('new-password')
                    ->required(),
            ])])
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form')
                    ->livewireSubmitHandler('save')
                    ->footer([
                        Actions::make([
                            Action::make('save')->label('Change password')->submit('save'),
                        ])->fullWidth()->key('form-actions'),
                    ]),
            ]);
    }

    /** Modals\ModalchangepasswordController::store() with `forced`, in the panel. */
    public function save(): void
    {
        $data = $this->form->getState();
        $user = $this->user();
        $row = $user ? DB::table('tbl_user')->where('userid', $user->getAuthIdentifier())->first() : null;

        $fail = function (string $message): void {
            Notification::make()->danger()->title('Please try again!')->body($message)->send();
        };

        if (! $row || ! Hash::check((string) $data['current'], (string) $row->password)) {
            $fail('Failed To Update: the current password is wrong.');

            return;
        }
        if ((string) $data['password'] !== (string) $data['confirmation']) {
            $fail('Failed To Update: the new passwords do not match.');

            return;
        }
        if (($errors = PasswordPolicy::errors((string) $data['password'], $row)) !== []) {
            $fail(implode(' ', $errors));

            return;
        }

        $this->store((int) $row->userid, (string) $data['password']);

        Notification::make()->success()->title('Password changed')->send();
        $this->redirect(Filament::getUrl());
    }

    private function store(int $userId, #[SensitiveParameter] string $password): void
    {
        PasswordPolicy::set($userId, $password, false);
        // A new password: every remembered browser asks for the two-factor code again.
        TwoFactor::forgetDevices($userId);

        // this browser stays signed in (AuthenticateSession compares the session's hash with the new
        // one), as Filament's own profile page does
        if (request()->hasSession()) {
            request()->session()->put([
                'password_hash_'.Filament::getAuthGuard() => (string) DB::table('tbl_user')->where('userid', $userId)->value('password'),
            ]);
        }
        Filament::auth()->user()?->refresh();
    }

    private function user(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? $user : null;
    }

    /** Signed in is enough: this page is where a user who may open nothing else yet is sent. */
    public static function canAccess(): bool
    {
        return Filament::auth()->check();
    }
}
