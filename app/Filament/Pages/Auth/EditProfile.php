<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Pages\Support\HasReadableWidth;
use App\Filament\Support\FormGrid;
use App\Models\User;
use App\Support\PasswordPolicy;
use App\Support\TwoFactor;
use Closure;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use SensitiveParameter;

/**
 * Panel profile page replacing modals/modalchangepassword.php and
 * modals/modalchangedisplaypicture.php: change the own password (after
 * verifying the old one) and upload a new .jpeg display picture to
 * public/assets/userdp/<random 9 digits>.jpeg (tbl_user.dppicid).
 *
 * Register it in AdminPanelProvider with ->profile(EditProfile::class).
 */
class EditProfile extends BaseEditProfile
{
    use HasReadableWidth;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('username')
                        ->label('Name')
                        ->readOnly()
                        ->dehydrated(false),

                    TextInput::make('useremail')
                        ->label('Email')
                        ->readOnly()
                        ->dehydrated(false),
                ]),

                Section::make('Change Password')
                    ->description('Leave the fields empty to keep the current password.')
                    ->gridContainer()
                    ->columns(FormGrid::COLUMNS)
                    ->schema([
                        $this->getCurrentPasswordFormComponent(),
                        $this->getPasswordFormComponent(),
                        $this->getPasswordConfirmationFormComponent(),
                    ]),

                Section::make('Display Picture')
                    ->schema([
                        Image::make(fn (): string => fetchdp($this->getUser()->userid), 'Current display picture')
                            ->imageHeight('6rem'),
                        FileUpload::make('displaypicture')
                            ->label('New display picture')
                            ->helperText('Choose file (.jpeg)')
                            ->acceptedFileTypes(['image/jpeg'])
                            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => self::storeDisplayPicture($file)),
                    ]),
            ]);
    }

    /** Legacy modalchangepassword.php: password_verify(old, stored hash) must pass. */
    protected function getCurrentPasswordFormComponent(): Component
    {
        return TextInput::make('currentPassword')
            ->label('Old Password')
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete('current-password')
            ->required(fn (Get $get): bool => filled($get('password')))
            ->rules([
                fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (filled($value) && ! Hash::check((string) $value, (string) $this->getUser()->getAttributeValue('password'))) {
                        $fail('Failed To Update: the old password is wrong.');
                    }
                },
            ])
            ->dehydrated(false);
    }

    /** New password: the password policy's rules (FTA plan F18), stored by PasswordPolicy::set() on save. */
    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('New Password')
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete('new-password')
            ->live(debounce: 500)
            ->same('passwordConfirmation')
            ->validationMessages(['same' => 'Failed To Update: the new passwords do not match.'])
            ->helperText(fn (): string => PasswordPolicy::describe())
            ->rule(fn () => function (string $attribute, #[SensitiveParameter] mixed $value, Closure $fail) {
                foreach (filled($value) ? PasswordPolicy::errors((string) $value, $this->getUser()) : [] as $error) {
                    $fail($error);
                }
            })
            ->dehydrated(fn (#[SensitiveParameter] $state): bool => filled($state));
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        return TextInput::make('passwordConfirmation')
            ->label('Confirm New Password')
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete('new-password')
            ->required(fn (Get $get): bool => filled($get('password')))
            ->dehydrated(false);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['password'], $data['remember_token']);
        $data['displaypicture'] = null;

        return $data;
    }

    /**
     * modalchangedisplaypicture.php: unlink the old <dppicid>.jpeg and store the new id;
     * modalchangepassword.php: update the password hash.
     */
    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        $newPicture = $data['displaypicture'] ?? null;
        unset($data['displaypicture']);

        if (filled($newPicture)) {
            $old = (string) ($record->dppicid ?? '');
            $oldPath = public_path('assets/userdp/'.$old.'.jpeg');
            if ($old !== '' && is_file($oldPath)) {
                @unlink($oldPath);
            }

            $data['dppicid'] = (int) $newPicture;
        }

        // FTA plan F18: a new password goes through the policy (history, date, no forced change)
        $newPassword = $data['password'] ?? null;
        unset($data['password']);

        if ($data !== []) {
            $record->update($data);
        }

        // A new password: every remembered browser asks for the two-factor code again.
        if (filled($newPassword) && $record instanceof User) {
            PasswordPolicy::set((int) $record->userid, (string) $newPassword, false);
            $record->refresh();
            TwoFactor::forgetDevices($record);
        }

        return $record;
    }

    protected function afterSave(): void
    {
        $this->data['currentPassword'] = null;
        $this->data['displaypicture'] = null;
    }

    /** Legacy: move_uploaded_file(..., "assets/userdp/<random 9 digits>.jpeg"); returns the new id. */
    public static function storeDisplayPicture(TemporaryUploadedFile $file): ?string
    {
        $random = generaterandomnumber(9);

        $dir = public_path('assets/userdp');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return @copy($file->getRealPath(), $dir.DIRECTORY_SEPARATOR.$random.'.jpeg') ? (string) $random : null;
    }
}
