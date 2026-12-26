<?php

namespace App\Filament\Resources\Roles\Schemas;

use App\Models\Role;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/**
 * Create / Edit Role: the name, then the permissions in three tabs:
 *  - Resources: one card per resource with its actions (View, Create, Edit, Delete, Print);
 *  - Pages: the other legacy pages (reports, settings, Shopify ...);
 *  - Special: SPECIAL permissions such as "documents of all users".
 * The Admin role has every permission, so its tabs are replaced by a notice.
 */
class RoleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Role')
                    ->components([
                        TextInput::make('name')
                            ->label('Name')
                            ->required()
                            ->maxLength(50)
                            ->unique(ignoreRecord: true),
                    ]),

                Callout::make('Admin can do everything')
                    ->description('The Admin role always has every permission; there is nothing to tick.')
                    ->info()
                    ->visible(fn (?Role $record): bool => (bool) $record?->isAdmin()),

                Tabs::make('Permissions')
                    ->hidden(fn (?Role $record): bool => (bool) $record?->isAdmin())
                    ->tabs([
                        Tab::make('Resources')
                            ->badge(fn (Get $get) => self::countResources($get) ?: null)
                            ->components([
                                Actions::make([
                                    Action::make('selectAllResources')
                                        ->label('Select all')
                                        ->link()
                                        ->action(fn (Set $set) => self::setAllResources($set, true)),
                                    Action::make('clearResources')
                                        ->label('Deselect all')
                                        ->link()
                                        ->color('gray')
                                        ->action(fn (Set $set) => self::setAllResources($set, false)),
                                ]),
                                Grid::make(['default' => 1, 'md' => 2, 'xl' => 3])
                                    ->components(self::resourceCards()),
                            ]),

                        Tab::make('Pages')
                            ->badge(fn (Get $get) => count((array) $get('pages')) ?: null)
                            ->components([
                                CheckboxList::make('pages')
                                    ->hiddenLabel()
                                    ->helperText('Reports, settings, Shopify and the other pages that are not part of a resource above (legacy page names).')
                                    ->options(fn (?Role $record) => Permissions::pageOptions($record?->permissionNames() ?? []))
                                    ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                                    ->searchable()
                                    ->bulkToggleable()
                                    ->live(),
                            ]),

                        Tab::make('Special')
                            ->badge(fn (Get $get) => count((array) $get('special')) ?: null)
                            ->components([
                                CheckboxList::make('special')
                                    ->hiddenLabel()
                                    ->options(Permissions::SPECIAL)
                                    ->live(),
                            ]),
                    ]),
            ]);
    }

    /** @return array<Section> one card per resource, in sidebar order */
    protected static function resourceCards(): array
    {
        $cards = [];

        foreach (Permissions::RESOURCES as $subject => [$label, $group]) {
            $cards[] = Section::make($label)
                ->description($group !== $label ? $group : null)
                ->hidden(fn (): bool => LegacyAccess::permissionOff($subject.'.view'))
                ->compact()
                ->components([
                    CheckboxList::make('resources.'.$subject)
                        ->hiddenLabel()
                        ->options(Permissions::actionsOf($subject))
                        ->columns(3)
                        ->gridDirection('row')
                        ->bulkToggleable()
                        ->live(),
                ]);
        }

        return $cards;
    }

    protected static function setAllResources(Set $set, bool $on): void
    {
        foreach (array_keys(Permissions::RESOURCES) as $subject) {
            $set('resources.'.$subject, $on ? array_keys(Permissions::actionsOf($subject)) : []);
        }
    }

    protected static function countResources(Get $get): int
    {
        $count = 0;
        foreach ((array) $get('resources') as $actions) {
            $count += count((array) $actions);
        }

        return $count;
    }
}
