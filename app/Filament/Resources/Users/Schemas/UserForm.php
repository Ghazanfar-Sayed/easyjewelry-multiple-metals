<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\FormGrid;
use App\Support\Legacy;
use App\Support\PasswordPolicy;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/**
 * Add / Edit User form (legacy modaladduser.php / modaledituser.php).
 * The password is only ever generated (never typed), like the old modal.
 */
class UserForm
{
    /** Legacy: every branch + "All" (0) when the session sees all branches, otherwise only its own branch. */
    public static function branchOptions(): array
    {
        if (Legacy::branch() === 0) {
            $options = DB::table('tbl_branch')->orderBy('id')->pluck('name', 'id')->all();
            $options[0] = 'All';

            return $options;
        }

        return [Legacy::branch() => (string) fetchbranchname(Legacy::branch())];
    }

    /** Only an admin may give the Admin role (1). */
    public static function roleOptions(): array
    {
        return DB::table('tbl_role')
            ->when(Legacy::role() !== 1, fn ($query) => $query->where('id', '<>', 1))
            ->orderBy('id')->pluck('name', 'id')->all();
    }

    public static function configure(Schema $schema): Schema
    {
        // Legacy swal texts: "Duplicate User" (add) / "Duplicate Name or Email" (edit).
        $duplicateMessage = $schema->getOperation() === 'create' ? 'Duplicate User' : 'Duplicate Name or Email';

        return $schema
            ->components([
                FormGrid::make([
                    TextInput::make('username')
                        ->label('Name')
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => $duplicateMessage]),

                    TextInput::make('useremail')
                        ->label('Email')
                        ->email()
                        ->required()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->validationMessages(['unique' => $duplicateMessage])
                        // Legacy stored strtolower($_POST[...]).
                        ->dehydrateStateUsing(fn ($state): string => strtolower(trim((string) $state))),

                    TextInput::make('password')
                        ->label('Password')
                        ->visibleOn('create')
                        ->readOnly()
                        ->required()
                        ->helperText('Click the key button to generate a password, then copy it and keep it safe !')
                        ->suffixAction(
                            Action::make('generate')
                                ->label('Generate Password')
                                ->icon(Heroicon::OutlinedKey)
                                ->action(fn (Set $set) => $set('password', UserResource::randomPassword()))
                        )
                        // FTA plan F18: the policy's rules (generated passwords meet them); CreateUser stores it
                        // with PasswordPolicy::columns() — changed at the first sign-in
                        ->rule(fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get) {
                            foreach (PasswordPolicy::errors((string) $value, (object) ['username' => $get('username'), 'useremail' => $get('useremail')]) as $error) {
                                $fail($error);
                            }
                        })
                        ->columnSpan(FormGrid::WIDE),

                    Select::make('branch')
                        ->label('Branch')
                        ->options(fn () => self::branchOptions())
                        ->default(fn () => Legacy::branch() === 0 ? null : Legacy::branch())
                        ->required(),

                    Select::make('role')
                        ->label('Role')
                        ->options(fn () => self::roleOptions())
                        ->required(),
                ]),
            ]);
    }
}
