<?php

namespace App\Filament\Resources\FixMetals\Pages;

use App\Filament\Resources\FixMetalAudits\FixMetalAuditResource;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\Support\DocumentViewActions;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\TransactionMath;
use App\Models\FixMetal;
use App\Support\DocumentFixing;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * Read-only "View Fixing" (legacy viewfixing.php, ViewfixingController).
 *
 * Figures of the legacy card: fixing number / ref, Rate (g) in the base currency,
 * Exchange Rate ($/AED), Rate (Ounce) in $, date, party, currency, the party exchange rate, memo,
 * pure weight (weight accuracy, as the legacy input used autonumericweight) and amount.
 *
 * Deviations from the legacy page, both noted in the report: the fixing type (Sell / Buy) is shown
 * as a badge - the legacy card had no type field although the column is stored and the list shows it -
 * and currency / exchange rate show the stored values (the legacy card only filled them from the
 * party ajax call, which never fires on a read-only page, so they stayed empty there).
 */
class ViewFixMetal extends ViewRecord
{
    protected static string $resource = FixMetalResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return LegacyAccess::allows(['viewfixing', 'viewfixings']);
    }

    /** validatepermission($sessionbranch, $branch) of the legacy page. */
    protected function authorizeAccess(): void
    {
        parent::authorizeAccess();

        abort_unless(static::canAccess(), 403);

        validatepermission(Legacy::sessionBranch(), $this->getRecord()->branch);
    }

    public function getTitle(): string|Htmlable
    {
        return 'View Fixing #'.$this->getRecord()->getKey();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return DocumentViewActions::branchName($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            // a fixing raised by a bill / invoice / opening changes with that document only
            EditAction::make()->color('warning')
                ->disabled(fn () => DocumentFixing::owner($this->getRecord()) !== null)
                ->tooltip(fn () => ($owner = DocumentFixing::owner($this->getRecord())) !== null ? DocumentFixing::lockMessage($owner) : null),
            DocumentViewActions::hedgeVoucher('fixing', (int) $this->getRecord()->getKey()),
            Action::make('log')
                ->label('Audit Log')
                ->icon(Heroicon::OutlinedClock)
                ->color('info')
                ->url(fn () => FixMetalAuditResource::urlForDocument((int) $this->getRecord()->getKey()))
                ->visible(fn () => Legacy::role() === 1),
        ];
    }

    public function infolist(Schema $schema): Schema
    {
        $exchangeAccuracy = TransactionMath::exchangeRateAccuracy();

        return $schema
            ->columns(1)
            ->components([
                Section::make('Fixing')
                    ->columns(['md' => 2, 'xl' => 3])
                    ->components([
                        TextEntry::make('id')->label('Fixing #')->weight('bold'),

                        TextEntry::make('fixingrefnumber')->label('Fixing Ref')->placeholder('-'),

                        TextEntry::make('type')->label('Fixing Type')->badge()
                            ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Sell (Metal to Currency)' : 'Buy (Currency to Metal)')
                            ->color(fn ($state) => (int) $state === 1 ? 'danger' : 'success'),

                        TextEntry::make('metal_type_id')->label('Metal')
                            ->state(fn (FixMetal $record) => DocumentFixing::linkLabel($record) ?? Metal::label($record->metal_type_id)),

                        TextEntry::make('metalgrate')->label('Rate (g)')
                            ->state(fn (FixMetal $record) => number_format((float) $record->metalgrate, $exchangeAccuracy).' '.fetchcurrencyabb(1)),

                        TextEntry::make('metalexchangerate')->label('Exchange Rate')
                            ->state(fn (FixMetal $record) => number_format((float) $record->metalexchangerate, $exchangeAccuracy).' $/AED'),

                        TextEntry::make('metalozrate')->label('Rate (Ounce)')
                            ->state(fn (FixMetal $record) => number_format((float) $record->metalozrate, $exchangeAccuracy).' $'),

                        TextEntry::make('date')->label('Date')
                            ->state(fn (FixMetal $record) => DocumentViewActions::date($record->date)),

                        TextEntry::make('party')->label('Party')
                            ->state(fn (FixMetal $record) => fetchpartyname($record->party)),

                        TextEntry::make('currency')->label('Currency')
                            ->state(fn (FixMetal $record) => fetchcurrencyabb($record->currency)),

                        TextEntry::make('exchangerate')->label('Exchange Rate')
                            ->state(fn (FixMetal $record) => number_format((float) $record->exchangerate, $exchangeAccuracy)),

                        TextEntry::make('memo')->label('Memo')->placeholder('-')->columnSpan(2),

                        TextEntry::make('pweight')->label('Pure Weight')->weight('bold')
                            ->state(fn (FixMetal $record) => DocumentViewActions::weight($record->pweight)),

                        TextEntry::make('amount')->label('Amount')->weight('bold')
                            ->state(fn (FixMetal $record) => DocumentViewActions::money($record->amount, $record->currency)),
                    ]),

                Section::make('Record')
                    ->columns(['md' => 2, 'xl' => 4])
                    ->collapsed()
                    ->components([
                        TextEntry::make('creator')->label('Creator')
                            ->state(fn (FixMetal $record) => fetchusername($record->creator)),
                        TextEntry::make('branch')->label('Branch')
                            ->state(fn (FixMetal $record) => fetchbranchname($record->branch)),
                        TextEntry::make('created_at')->label('Created')
                            ->state(fn (FixMetal $record) => LegacyList::fmtDate($record->created_at, 'd/M/Y h:i A') ?: '-'),
                        TextEntry::make('edited_at')->label('Edited')
                            ->state(fn (FixMetal $record) => LegacyList::fmtDate($record->edited_at, 'd/M/Y h:i A') ?: '-'),
                    ]),
            ]);
    }
}
