<?php

namespace App\Filament\Resources\FixMetals\Tables;

use App\Filament\Resources\FixMetalAudits\FixMetalAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Models\FixMetal;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
 */
class FixMetalsTable
{
    public const IN_TYPE = 19;

    public static function locked(FixMetal $record): bool
    {
        static $cache = [];

        return $cache[$record->id] ??= validateeditanddeletein(self::IN_TYPE, $record->id);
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
                TextColumn::make('pweight')->label('P.Weight')->sortable()->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(number_format((float) $state, $amountAccuracy).' <b>g</b>')),
                LegacyList::moneyColumn('amount', 'Amount'),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
                LegacyList::timestampColumn('created_at', 'Created'),
                LegacyList::timestampColumn('edited_at', 'Edited'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('type')->label('Fixing Type')->options([1 => 'Sell (Metal to Currency)', 2 => 'Buy (Currency to Metal)']),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (FixMetal $record) => FixMetalAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning'),
                LegacyList::deleteAction(LegacyDeleter::FIX_METAL, 'fixing')
                    ->disabled(fn (FixMetal $record) => self::locked($record))
                    ->tooltip(fn (FixMetal $record) => self::locked($record) ? 'Fixing is in use and cannot be deleted' : null),
            ]);
    }
}
