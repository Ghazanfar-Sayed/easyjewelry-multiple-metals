<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Support\HasPermissions;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\Role;
use App\Models\User;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\PasswordPolicy;
use App\Support\TwoFactor;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Filament replacement for viewusers.php + modals/modaladduser.php,
 * modaledituser.php and modalgeneratepassword.php (+ ajaxdelete type 1).
 */
class UserResource extends Resource
{
    use HasPermissions {
        getAuthorizationResponse as permissionAuthorizationResponse;
    }

    /** Role permissions user.view / .create / .edit / .delete (App\Support\Permissions). */
    protected static string $permission = 'user';

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Users';

    protected static ?string $modelLabel = 'user';

    protected static ?string $pluralModelLabel = 'Users';

    protected static ?string $navigationLabel = 'View Users';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'username';

    /** Same rule as the legacy sidebar: admins, or roles whose allowedurls include viewusers.php. */
    public static function canAccess(): bool
    {
        return LegacyAccess::allows('viewusers');
    }

    /**
     * Admin accounts can only be changed by an admin; otherwise user.edit would let a role reset an
     * admin's password or promote someone to Admin.
     */
    public static function canManage(Model $record): bool
    {
        return Role::mayManageUser($record->role);
    }

    /** user.* permissions, and admin accounts stay out of reach of non-admins (edit / delete / password). */
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        if ($record !== null && ! static::canManage($record) && $action !== 'view' && $action !== 'viewAny') {
            return Response::deny();
        }

        return static::permissionAuthorizationResponse($action, $record);
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    /**
     * The legacy modals' character set (a-z, A-Z, 0-9, symbols) and length (12), now with one of each
     * and the policy's minimum length (FTA plan F18, App\Support\PasswordPolicy::generate()).
     */
    public static function randomPassword(int $length = 12): string
    {
        return PasswordPolicy::generate($length);
    }

    /** The legacy list disabled the password/delete buttons on the logged-in user's own row. */
    public static function isSameUser(User $record): bool
    {
        return (int) $record->userid === Legacy::userId();
    }

    public static function isDeleted(User $record): bool
    {
        return (int) $record->deleted === 1;
    }

    /**
     * modals/modalgeneratepassword.php: show a freshly generated password and
     * store its bcrypt hash on save. The account's "remember me" tokens
     * (tbl_token_auth) are dropped as well, as modaledituser.php did, so the
     * account has to log in again with the new password.
     */
    public static function generatePasswordAction(): Action
    {
        return Action::make('generatePassword')
            ->label('Generate Password')
            ->icon(Heroicon::OutlinedKey)
            ->color('info')
            ->modalHeading('Generate Password')
            ->modalDescription('Note: Copy the password and keep it safe !')
            ->modalSubmitActionLabel('Save')
            ->fillForm(fn (): array => ['password' => self::randomPassword()])
            ->schema([
                TextInput::make('password')
                    ->label('Password')
                    ->readOnly()
                    ->required()
                    ->suffixAction(
                        Action::make('regenerate')
                            ->label('Generate Password')
                            ->icon(Heroicon::OutlinedArrowPath)
                            ->action(fn (Set $set) => $set('password', self::randomPassword()))
                    ),
            ])
            ->authorize(fn (User $record): bool => self::canEdit($record))
            ->disabled(fn (User $record): bool => self::isSameUser($record) || self::isDeleted($record))
            ->tooltip(fn (User $record): ?string => self::isDeleted($record)
                ? 'User is deleted'
                : (self::isSameUser($record) ? 'Use your profile page to change your own password' : null))
            ->action(function (User $record, array $data, Action $action): void {
                // FTA plan F18: the policy's rules; the user changes it at the next sign-in
                if (($errors = PasswordPolicy::errors((string) $data['password'], $record)) !== []) {
                    Notification::make()->danger()->title('Password not changed')->body(implode(' ', $errors))->send();
                    $action->halt();
                }
                PasswordPolicy::set((int) $record->userid, (string) $data['password'], true);

                DB::table('tbl_token_auth')->where('username', strtolower((string) $record->useremail))->delete();
                TwoFactor::forgetDevices($record);

                Notification::make()->success()->title('Password updated')->send();
            });
    }

    /**
     * Port-era: switch the user's two-factor authentication off (lost or new phone) — the
     * authenticator secret, recovery codes, e-mail codes and remembered browsers
     * (App\Support\TwoFactor::reset()). A role that must use it sets it up again at the next sign-in.
     */
    public static function resetTwoFactorAction(): Action
    {
        return Action::make('resetTwoFactor')
            ->label('Reset 2FA')
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Reset two-factor authentication?')
            ->modalDescription(fn (User $record): string => $record->username.' will sign in with the password only'
                .($record->mustUseTwoFactor() ? ' and must set up two-factor authentication again.' : ' until they set it up again.'))
            ->modalSubmitActionLabel('Reset')
            ->authorize(fn (User $record): bool => self::canEdit($record))
            ->disabled(fn (User $record): bool => self::isDeleted($record) || ! $record->hasTwoFactorEnabled())
            ->tooltip(fn (User $record): ?string => $record->hasTwoFactorEnabled() ? null : 'Two-factor authentication is off')
            ->action(function (User $record): void {
                TwoFactor::reset($record);

                Notification::make()->success()->title('Two-factor authentication reset')->send();
            });
    }

    /**
     * ajax/ajaxdelete.php type 1 - the legacy soft delete: random password,
     * deleted = 1, and the old <username>.jpeg display picture removed.
     */
    public static function softDeleteAction(): Action
    {
        return Action::make('softDelete')
            ->label('Delete')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Are you sure?')
            ->modalDescription('Once deleted, you will not be able to recover the user !')
            ->modalSubmitActionLabel('Delete')
            ->authorize(fn (User $record): bool => self::canDelete($record))
            ->disabled(fn (User $record): bool => self::isSameUser($record) || self::isDeleted($record))
            ->tooltip(fn (User $record): ?string => self::isDeleted($record)
                ? 'User is already deleted'
                : (self::isSameUser($record) ? 'You cannot delete your own account' : null))
            ->action(function (User $record): void {
                $path = public_path('assets/userdp/'.$record->username.'.jpeg');
                if (file_exists($path)) {
                    @unlink($path);
                }

                DB::table('tbl_user')->where('userid', (int) $record->userid)->update([
                    'password' => Hash::make(Str::random(12)),
                    'deleted' => 1,
                ]);

                Notification::make()->success()->title('User deleted')->send();
            });
    }
}
