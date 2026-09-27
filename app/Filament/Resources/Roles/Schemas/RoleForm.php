<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Filament\Resources\Roles\RoleResource;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Edit Role form: the comma-separated tbl_role.allowedurls string is shown
 * as a checkbox list of legacy page names (see EditRole for the mapping).
 */
class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('name')
                    ->label('Role')
                    ->readOnly()
                    ->dehydrated(false),

                Toggle::make('all_pages')
                    ->label('All pages')
                    ->helperText('Stores "all" in allowedurls: the role may open every page (the Admin role).')
                    ->live()
                    ->dehydrated(false),

                CheckboxList::make('allowedurls')
                    ->label('Allowed pages')
                    ->helperText('Legacy page names; each one is stored as "<name>.php" in tbl_role.allowedurls.')
                    ->options(fn ($record) => self::options($record?->allowedurls))
                    ->columns(3)
                    ->searchable()
                    ->bulkToggleable()
                    ->hidden(fn (Get $get): bool => (bool) $get('all_pages')),
            ]);
    }

    /** Page routes plus any stored value that no longer has a route (so it is not silently dropped). */
    public static function options(?string $stored): array
    {
        $options = RoleResource::pageOptions();

        foreach (RoleResource::explodeUrls($stored) as $url) {
            if ($url !== RoleResource::ALL && ! isset($options[$url])) {
                $options[$url] = preg_replace('/\.php$/', '', $url).' (no route)';
            }
        }

        return $options;
    }
}
