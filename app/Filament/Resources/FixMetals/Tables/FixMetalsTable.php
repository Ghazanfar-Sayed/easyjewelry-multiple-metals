<?php

namespace App\Filament\Resources\FixMetals\Tables;

use App\Filament\Resources\FixMetalAudits\FixMetalAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Models\FixMetal;
use App\Services\Deletion\LegacyDeleter;
use App\Support\DocumentFixing;
use App\Support\HedgeFixingVoucher;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalListing;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Metal Fixings > View Fixings" (legacy viewfixings.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, last edited first;
 *  - type 1 = "Sell (Metal to Currency)", otherwise "Buy (Currency to Metal)";
 *  - P.Weight formatted with amount_accuracy (legacy quirk, kept);
 *  - Delete disabled when validateeditanddeletein(19, id) is true (Edit stays enabled, as in legacy);
 *  - delete = ajaxdelete type 19.
 *
 * A fixing raised by a bill / invoice / opening (DocumentFixing::owner()) has Edit and Delete off: it
 * changes with that document only (its save, Unfix or delete).
 *
 * Added with the metal types (App\Support\MetalListing), when the branch trades more than one metal:
 * a Metal column (the fixing's metal_type_id; the only fixing of a mixed invoice / bill raised before
 * per-metal fixings shows each metal with its part of the weight) and a Metal filter (the fixings of
 * that metal, P.Weight and Amount that metal's part). One metal: as before.
 */
class FixMetalsTable
{
    public const IN_TYPE = 19;

    public static function locked(FixMetal $record): bool
    {
        static $cache = [];

        return $cache[$record->id] ??= validateeditanddeletein(self::IN_TYPE, $record->id);
    }

    /** Why the fixing has no Edit / Delete (it belongs to a bill / invoice / opening), null when it is stand-alone. */
    public static function ownerLock(FixMetal $record): ?string
    {
        static $cache = [];

        if (! array_key_exists($record->id, $cache)) {
            $owner = DocumentFixing::owner($record);
            $cache[$record->id] = $owner !== null ? DocumentFixing::lockMessage($owner) : null;
        }

        return $cache[$record->id];
    }

    /** The fixing's pure weight and amount per metal (MetalListing::fixingParts()). */
    public static function metalParts(FixMetal $record): array
    {
        static $cache = [];

        return $cache[$record->id] ??= MetalListing::fixingParts(collect([(object) [
            'id' => (int) $record->id,
            'pweight' => (float) $record->pweight,
            'amount' => (float) $record->amount,
            'metal_type_id' => $record->metal_type_id,
            'invoice_id' => (int) $record->invoice_id,
            'bill_id' => (int) $record->bill_id,
        ]]))[(int) $record->id] ?? [];
    }

    /** Whether the list shows the metals (the branch trades more than one). */
    public static function showsMetals(): bool
    {
        return MetalListing::options(Legacy::sessionBranch()) !== [];
    }

    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('edited_at', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Fixing ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('type')->label('Fixing Type')->badge()
                    ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Sell (Metal to Currency)' : 'Buy (Currency to Metal)')
                    ->color(fn ($state) => (int) $state === 1 ? 'danger' : 'success'),
                TextColumn::make('fixingrefnumber')->label('Fixing Ref')->searchable(),
                LegacyList::partyColumn(),
                TextColumn::make('memo')->label('Memo')->searchable()->wrap(),
                TextColumn::make('metal')->label('Metal')
                    ->visible(fn () => self::showsMetals())
                    ->state(fn (FixMetal $record, $livewire) => ($only = MetalListing::filtered($livewire)) !== null
                        ? Metal::label($only)
                        : MetalListing::names(self::metalParts($record))),
                // several metals (an old fixing of a mixed document): each with its part; the filter: that metal's part
                TextColumn::make('pweight')->label('P.Weight')->sortable()->html()
                    ->formatStateUsing(fn ($state, FixMetal $record, $livewire) => new HtmlString(self::showsMetals()
                        ? MetalListing::cell(self::metalParts($record), 'pweight', $amountAccuracy, MetalListing::filtered($livewire))
                        : number_format((float) $state, $amountAccuracy).' <b>g</b>')),
                LegacyList::moneyColumn('amount', 'Amount')
                    ->formatStateUsing(fn ($state, FixMetal $record, $livewire) => LegacyList::amount(
                        self::showsMetals() && ($only = MetalListing::filtered($livewire)) !== null ? (self::metalParts($record)[$only]['amount'] ?? 0) : $state,
                        $amountAccuracy,
                        fetchcurrencyabb($record->currency)
                    )),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
                LegacyList::timestampColumn('created_at', 'Created'),
                LegacyList::timestampColumn('edited_at', 'Edited'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                // the fixings with a part of that metal (only the metals the user's branch trades)
                SelectFilter::make('metal')->label('Metal')
                    ->options(fn () => MetalListing::options(Legacy::sessionBranch()))
                    ->visible(fn () => self::showsMetals())
                    ->query(fn (Builder $query, array $data) => is_numeric($data['value'] ?? null)
                        ? $query->whereIn('id', MetalListing::fixingIdsOf((int) $data['value'], branch_scope(DB::table('tbl_fix_metal'), 'branch', Legacy::sessionBranch())
                            ->get(['id', 'pweight', 'amount', 'metal_type_id', 'invoice_id', 'bill_id'])) ?: [0])
                        : $query),
                SelectFilter::make('type')->label('Fixing Type')->options([1 => 'Sell (Metal to Currency)', 2 => 'Buy (Currency to Metal)']),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (FixMetal $record) => FixMetalAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                // the Sales / Purchase Fixing Hedge Voucher (App\Support\HedgeFixingVoucher), fix_metal.print
                LegacyList::printLink(fn (FixMetal $record) => HedgeFixingVoucher::url('fixing', $record->id))
                    ->tooltip('Print hedge voucher'),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning')
                    ->disabled(fn (FixMetal $record) => self::ownerLock($record) !== null)
                    ->tooltip(fn (FixMetal $record) => self::ownerLock($record)),
                LegacyList::deleteAction(LegacyDeleter::FIX_METAL, 'fixing')
                    ->disabled(fn (FixMetal $record) => self::ownerLock($record) !== null || self::locked($record))
                    ->tooltip(fn (FixMetal $record) => self::ownerLock($record) ?? (self::locked($record) ? 'Fixing is in use and cannot be deleted' : null)),
            ]);
    }
}
