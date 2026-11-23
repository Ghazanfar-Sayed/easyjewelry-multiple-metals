<?php

namespace App\Filament\Resources\Parties\Tables;

use App\Filament\Pages\FindTransactions;
use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\Parties\Actions\PartyOpeningAction;
use App\Filament\Resources\Parties\PartyResource;
use App\Models\Party;
use App\Models\PartyType;
use App\Support\Countries;
use App\Support\Emirates;
use App\Support\Legacy;
use App\Support\PartyEInvoice;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * "View Parties" list (legacy viewparties.php): parties of the user's
 * branch grouped by type (tbl_party_type), attachment count, edit / delete (both disabled for
 * salesmen, delete also when the party is referenced anywhere).
 */
class PartiesTable
{
    /** legacy: count(glob("attachments/parties/<id>/*")) */
    public static function attachmentCount(Party $party): int
    {
        static $cache = [];

        return $cache[$party->id] ??= count(
            Storage::disk('local')->files(config('legacy.attachments_dir').'/parties/'.$party->id)
        );
    }

    /** fetchpartbal() once per row: [name, unfix pweight bal, fix currency bal, currency id, abb, rate, unfix gweight bal] */
    public static function balance(Party $party): array
    {
        static $cache = [];

        return $cache[$party->id] ??= fetchpartbal($party->id);
    }

    /** legacy: validatedeleteparty($id) == 1 -> delete button disabled */
    public static function inUse(Party $party): bool
    {
        static $cache = [];

        return $cache[$party->id] ??= validatedeleteparty($party->id);
    }

    /** Why the delete action is disabled. */
    public static function deleteTip(Party $party): ?string
    {
        if ($party->is_system) {
            return 'Default shareholder: it can be edited but not deleted';
        }

        return self::inUse($party) ? 'Party is in use and cannot be deleted' : null;
    }

    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy', 2);
        $weightAccuracy = (int) cfg('weight_accuracy', 3);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('id')
            ->striped()
            ->defaultGroup(
                Group::make('type')
                    ->label('Type')
                    ->getTitleFromRecordUsing(fn (Party $record) => PartyResource::typeName($record->type))
                    ->collapsible()
            )
            ->columns([
                TextColumn::make('type')->label('Type')->badge()
                    ->formatStateUsing(fn ($state) => PartyResource::typeName($state))
                    ->color(fn ($state) => PartyType::color($state)),
                TextColumn::make('id')->label('ID')->sortable()->weight('bold'),
                TextColumn::make('party_name')->label('Name')->sortable()->searchable()
                    // legacy: fetchpartyname() = "party_name contact_number"
                    ->state(fn (Party $record) => fetchpartyname($record->id)),
                TextColumn::make('description')->label('Description')->searchable()->wrap()->limit(60)
                    ->state(fn (Party $record) => new HtmlString((string) $record->description))->html(),
                TextColumn::make('contact_number')->label('Contact Number')->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('trn')->label('TRN')->searchable(),
                // FTA plan F3: the tax profile (App\Support\PartyTax)
                IconColumn::make('vat_registered')->label('VAT Reg.')->boolean()->toggleable(),
                // E-invoicing W0 (App\Support\PartyEInvoice): ready / data missing, for parties with a TRN
                TextColumn::make('einvoice')->label('E-invoice')->badge()
                    ->state(fn (Party $record): ?string => PartyEInvoice::badge($record->getAttributes())['label'] ?? null)
                    ->color(fn (Party $record): string => PartyEInvoice::badge($record->getAttributes())['color'] ?? 'gray')
                    ->tooltip(fn (Party $record): ?string => PartyEInvoice::badge($record->getAttributes())['tooltip'] ?? null)
                    ->toggleable(),
                TextColumn::make('country')->label('Country')
                    ->formatStateUsing(fn (?string $state, Party $record): string => Countries::isUae($state)
                        ? trim('UAE '.Emirates::name($record->emirate))
                        : Countries::name($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('currency')->label('Currency')
                    ->state(fn (Party $record) => (string) fetchcurrencyabb($record->currency)),
                TextColumn::make('branch')->label('Branch')->weight('bold')
                    ->state(fn (Party $record) => (string) fetchbranchname($record->branch)),
                TextColumn::make('attachments')->label('Attachment(s)')->badge()
                    ->icon(Heroicon::OutlinedPaperClip)
                    ->state(fn (Party $record) => self::attachmentCount($record))
                    ->color(fn (Party $record) => self::attachmentCount($record) > 0 ? 'success' : 'gray'),
                // fetchpartbal() is expensive (dozens of queries per party), so the
                // balance columns are opt-in.
                TextColumn::make('metal_balance')->label('Metal Balance')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Party $record) => number_format((float) self::balance($record)[1], $weightAccuracy).' g'),
                TextColumn::make('currency_balance')->label('Currency Balance')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Party $record) => number_format((float) self::balance($record)[2], $amountAccuracy).' '.self::balance($record)[4]),
            ])
            ->filters([
                SelectFilter::make('type')->label('Type')->options(fn () => PartyType::options()),
                SelectFilter::make('branch')->options(fn () => PartyResource::branchOptions()),
                SelectFilter::make('currency')->options(fn () => PartyResource::currencyOptions()),
                // FTA plan F3: data quality of the tax profile
                TernaryFilter::make('vat_registered')->label('VAT registered'),
                Filter::make('tax_incomplete')
                    ->label('Tax details incomplete')
                    ->query(fn (Builder $query): Builder => $query->where('vat_registered', 1)->where(fn (Builder $q) => $q
                        ->where('address', '')
                        ->orWhere(fn (Builder $uae) => $uae->where('country', 'AE')->where(fn (Builder $e) => $e->where('emirate', '')->orWhereRaw("trn NOT REGEXP '^[0-9]{15}$'")))))
                    ->indicator('VAT registered, but missing an address, an emirate or a 15-digit TRN'),
                // E-invoicing W0: has a TRN but lacks a buyer field of the e-invoice
                Filter::make('einvoice_missing')
                    ->label(PartyEInvoice::FILTER_LABEL)
                    ->query(fn (Builder $query): Builder => PartyEInvoice::whereMissing($query))
                    ->indicator(PartyEInvoice::FILTER_LABEL),
            ])
            ->recordActions([
                Action::make('statement')
                    ->label('Statement')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('info')
                    ->url(fn (Party $record) => PartyStatement::getUrl(['party' => $record->id])),
                // every document of the party (Transaction Search)
                Action::make('history')
                    ->label('History')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('info')
                    ->url(fn (Party $record) => FindTransactions::getUrl(['party' => $record->id]))
                    ->visible(fn () => FindTransactions::canAccess()),
                // party.edit / party.delete (the legacy list disabled both for salesmen, role 2)
                EditAction::make(),
                PartyOpeningAction::make()
                    ->authorize(fn () => PartyResource::permits('edit')),
                Action::make('attachments')
                    ->label(fn (Party $record) => 'Attachments ('.self::attachmentCount($record).')')
                    ->icon(Heroicon::OutlinedPaperClip)
                    ->color(fn (Party $record) => self::attachmentCount($record) > 0 ? 'success' : 'gray')
                    // The attachment modal (ajaxgetattachmentpath / upload) is still legacy-only.
                    ->url(fn () => url('/viewparties')),
                DeleteAction::make()
                    ->disabled(fn (Party $record) => self::inUse($record))
                    ->tooltip(fn (Party $record) => self::deleteTip($record))
                    ->successNotification(Notification::make()->success()->title('Party deleted')),
            ]);
    }
}
