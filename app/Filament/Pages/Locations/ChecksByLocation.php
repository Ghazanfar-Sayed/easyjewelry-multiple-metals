<?php

namespace App\Filament\Pages\Locations;

use App\Filament\Resources\Locations\LocationResource;
use App\Models\LocationCheck;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Url;

/**
 * Filament replacement for viewchecksbylocation.php
 * (ViewchecksbylocationController) — "Inventory Locations > View Location Checks":
 * the tbl_location_check log of one location (?id=<location>), opened from the
 * Checks action of the Locations list.
 *
 * Legacy rules reproduced 1:1:
 *  - rows are tbl_location_check where location_id = ?id= (no branch scoping:
 *    tbl_location has no branch column);
 *  - the date cell prints d/M/Y H:i:s in red;
 *  - "Check Location" stamps a new row exactly like modals/modalchecklocation.php;
 *  - Delete removes the row like ajax/ajaxdelete.php case 35 (the legacy referenced
 *    an undefined $disabled, so the button was never disabled).
 */
class ChecksByLocation extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Inventory Locations';

    protected static ?string $slug = 'locations/checks';

    protected string $view = 'filament.pages.table-page';

    /** ?id= of the legacy page (the location). */
    #[Url(as: 'id')]
    public ?int $recordId = 0;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows(['viewchecksbylocation', 'viewlocations']);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return new HtmlString('<b>'.e((string) (fetchlocationcode($this->recordId) ?? '')).'</b>');
    }

    protected function getHeaderActions(): array
    {
        return [
            // modals/modalchecklocation.php (checklocation)
            Action::make('check')
                ->label('Check Location')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('warning')
                ->modalHeading('Check Location')
                ->modalSubmitActionLabel('Save')
                ->modalWidth('lg')
                ->fillForm(fn (): array => ['location' => (string) (fetchlocationcode($this->recordId) ?? '')])
                ->schema([
                    TextInput::make('location')->label('Location')->disabled()->dehydrated(false),
                    TextInput::make('remarkschecklocation')->label('Remarks')->placeholder('Remarks')->maxLength(1000),
                ])
                ->action(function (array $data): void {
                    DB::table('tbl_location_check')->insert([
                        'date' => date('Y-m-d H:i:s'),
                        'remarks' => (string) ($data['remarkschecklocation'] ?? ''),
                        'location_id' => (int) $this->recordId,
                        'creator' => Legacy::userId(),
                    ]);
                    Notification::make()->success()->title('Location checked')->send();
                }),
            Action::make('locations')
                ->label('Locations')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(fn (): string => LocationResource::getUrl('index')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => LocationCheck::query()->where('location_id', (int) $this->recordId))
            ->defaultSort('id', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('id')->label('#')->weight('bold')->sortable(),
                TextColumn::make('date')->label('Date')->sortable()->weight('bold')->color('danger')
                    ->formatStateUsing(function ($state) {
                        $ts = strtotime((string) $state);

                        return $ts ? date('d/M/Y H:i:s', $ts) : '';
                    }),
                TextColumn::make('remarks')->label('Remarks')->searchable()->wrap(),
                TextColumn::make('creator')->label('Creator')
                    ->state(fn (LocationCheck $record) => fetchusername($record->creator)),
            ])
            ->recordActions([
                // ajax/ajaxdelete.php case 35
                Action::make('delete')
                    ->label('Delete')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Are you sure?')
                    ->modalDescription('Once deleted, you will not be able to recover the check !')
                    ->modalSubmitActionLabel('Delete')
                    ->action(function (LocationCheck $record): void {
                        DB::table('tbl_location_check')->where('id', (int) $record->id)->delete();
                        Notification::make()->success()->title('Check deleted')->send();
                    }),
            ]);
    }
}
