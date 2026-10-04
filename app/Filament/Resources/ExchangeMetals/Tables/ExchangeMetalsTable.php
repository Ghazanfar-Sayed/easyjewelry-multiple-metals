<?php

namespace App\Filament\Resources\ExchangeMetals\Tables;

use App\Filament\Resources\ExchangeMetalAudits\ExchangeMetalAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Models\ExchangeMetal;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Metal Exchanges > View Exchanges" (legacy viewexchangesem.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, last edited first;
 *  - out / in gross & pure weight sums from tbl_exchange_metal_details (type 1 = out, 2 = in);
 *  - "Pure in/out difference" = in P.Weight - out P.Weight, red when negative, blue with a
 *    leading "+" when positive, grey when zero;
 *  - Edit / Delete disabled once barcodes taken in are sold / on layaway / on Shopify
 *    (validateeditanddeletein(3, id));
 *  - delete = ajaxdelete type 17.
 *
 * The "set party" modal that opened from the In P.Weight cell (ajaxsetpartymetalexchange)
 * is the Party select on the Filament edit page.
 */
class ExchangeMetalsTable
{
    public const IN_TYPE = 3;

    /** @return array{tgweightout: float, tpweightout: float, tgweightin: float, tpweightin: float} */
    public static function sums(ExchangeMetal $record): array
    {
        static $cache = [];

        if (isset($cache[$record->id])) {
            return $cache[$record->id];
        }

        $out = DB::table('tbl_exchange_metal_details')->where('type', 1)->where('exchange_metal_id', $record->id)
            ->selectRaw('SUM(gweight) AS tgweightout, SUM(pweight) AS tpweightout')->first();
        $in = DB::table('tbl_exchange_metal_details')->where('type', 2)->where('exchange_metal_id', $record->id)
            ->selectRaw('SUM(gweight) AS tgweightin, SUM(pweight) AS tpweightin')->first();

        return $cache[$record->id] = [
            'tgweightout' => (float) ($out->tgweightout ?? 0),
            'tpweightout' => (float) ($out->tpweightout ?? 0),
            'tgweightin' => (float) ($in->tgweightin ?? 0),
            'tpweightin' => (float) ($in->tpweightin ?? 0),
        ];
    }

    public static function locked(ExchangeMetal $record): bool
    {
        static $cache = [];

        return $cache[$record->id] ??= validateeditanddeletein(self::IN_TYPE, $record->id);
    }

    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $grams = fn (float $v) => new HtmlString(number_format($v, $weightAccuracy).' <b>g</b>');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('edited_at', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Exchange ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('memo')->label('Memo')->searchable()->wrap(),
                TextColumn::make('out_gweight')->label('Out G.Weight (g)')->html()
                    ->state(fn (ExchangeMetal $record) => $grams(self::sums($record)['tgweightout'])),
                TextColumn::make('in_gweight')->label('In G.Weight (g)')->html()
                    ->state(fn (ExchangeMetal $record) => $grams(self::sums($record)['tgweightin'])),
                TextColumn::make('out_pweight')->label('Out P.Weight (g)')->html()
                    ->state(fn (ExchangeMetal $record) => $grams(self::sums($record)['tpweightout'])),
                TextColumn::make('in_pweight')->label('In P.Weight (g)')->html()
                    ->state(fn (ExchangeMetal $record) => $grams(self::sums($record)['tpweightin'])),
                TextColumn::make('pure_diff')->label('Pure in/out difference')->badge()->size('lg')
                    ->state(function (ExchangeMetal $record) use ($weightAccuracy) {
                        $s = self::sums($record);
                        $diff = $s['tpweightin'] - $s['tpweightout'];

                        return ($diff > 0 ? '+' : '').number_format($diff, $weightAccuracy).' g';
                    })
                    ->color(function (ExchangeMetal $record) {
                        $s = self::sums($record);
                        $diff = $s['tpweightin'] - $s['tpweightout'];

                        return $diff < 0 ? 'danger' : ($diff > 0 ? 'info' : 'gray');
                    }),
                LegacyList::barcodingStatusColumn(self::IN_TYPE),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
                LegacyList::timestampColumn('created_at', 'Created'),
                LegacyList::timestampColumn('edited_at', 'Edited'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (ExchangeMetal $record) => ExchangeMetalAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                ViewAction::make()->color('info'),
                EditAction::make()->color('warning')
                    ->disabled(fn (ExchangeMetal $record) => self::locked($record))
                    ->tooltip(fn (ExchangeMetal $record) => self::locked($record) ? 'Exchanged items have been sold, put on layaway or listed on Shopify' : null),
                LegacyList::deleteAction(LegacyDeleter::EXCHANGE_METAL, 'exchange')
                    ->disabled(fn (ExchangeMetal $record) => self::locked($record))
                    ->tooltip(fn (ExchangeMetal $record) => self::locked($record) ? 'Exchanged items have been sold, put on layaway or listed on Shopify' : null),
            ]);
    }
}
