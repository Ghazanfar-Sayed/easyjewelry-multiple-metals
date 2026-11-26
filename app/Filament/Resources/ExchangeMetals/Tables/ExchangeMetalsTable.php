<?php

namespace App\Filament\Resources\ExchangeMetals\Tables;

use App\Filament\Resources\ExchangeMetalAudits\ExchangeMetalAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Models\ExchangeMetal;
use App\Services\Deletion\LegacyDeleter;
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
 *
 * Added with the metal types (App\Support\MetalListing), when the branch trades more than one metal:
 * a Metal column (the metals of the exchange's lines' items), a Metal filter (the exchanges with a
 * line of that metal, out / in weights and the pure difference that metal's part only), and an
 * exchange of several metals shows each metal with its own out / in weights and its own pure in/out
 * difference (a badge per metal, never one difference of different metals). One metal: as before.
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

    /** The exchange's out / in weights and pure difference per metal (MetalListing::exchangeSums()). */
    public static function metalSums(ExchangeMetal $record): array
    {
        static $cache = [];

        return $cache[$record->id] ??= MetalListing::exchangeSums([(int) $record->id])[(int) $record->id] ?? [];
    }

    /** Whether the list shows the metals (the branch trades more than one). */
    public static function showsMetals(): bool
    {
        return MetalListing::options(Legacy::sessionBranch()) !== [];
    }

    /**
     * The pure in/out difference badge(s): one per metal for an exchange of several metals (no filter),
     * else the one figure (that metal's with the filter).
     *
     * @return string|list<string>
     */
    public static function difference(ExchangeMetal $record, $livewire, int $accuracy): string|array
    {
        $signed = fn (float $diff) => ($diff > 0 ? '+' : '').number_format($diff, $accuracy).' g';

        if (! self::showsMetals()) {
            $s = self::sums($record);

            return $signed($s['tpweightin'] - $s['tpweightout']);
        }

        $lines = self::metalSums($record);
        $only = MetalListing::filtered($livewire);
        if ($only !== null || count($lines) <= 1) {
            return $signed(MetalListing::sum($lines, 'diff', $only));
        }

        $badges = [];
        foreach ($lines as $metal => $values) {
            $badges[] = Metal::label($metal).' '.$signed((float) $values['diff']);
        }

        return $badges;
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
        // several metals: each with its own weight; the Metal filter: that metal's part
        $weight = fn (ExchangeMetal $record, $livewire, string $legacy, string $column) => self::showsMetals()
            ? new HtmlString(MetalListing::cell(self::metalSums($record), $column, $weightAccuracy, MetalListing::filtered($livewire)))
            : $grams(self::sums($record)[$legacy]);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('edited_at', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Exchange ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('memo')->label('Memo')->searchable()->wrap(),
                TextColumn::make('metal')->label('Metal')
                    ->visible(fn () => self::showsMetals())
                    ->state(fn (ExchangeMetal $record, $livewire) => ($only = MetalListing::filtered($livewire)) !== null
                        ? Metal::label($only)
                        : MetalListing::names(self::metalSums($record))),
                TextColumn::make('out_gweight')->label('Out G.Weight (g)')->html()
                    ->state(fn (ExchangeMetal $record, $livewire) => $weight($record, $livewire, 'tgweightout', 'out_g')),
                TextColumn::make('in_gweight')->label('In G.Weight (g)')->html()
                    ->state(fn (ExchangeMetal $record, $livewire) => $weight($record, $livewire, 'tgweightin', 'in_g')),
                TextColumn::make('out_pweight')->label('Out P.Weight (g)')->html()
                    ->state(fn (ExchangeMetal $record, $livewire) => $weight($record, $livewire, 'tpweightout', 'out_p')),
                TextColumn::make('in_pweight')->label('In P.Weight (g)')->html()
                    ->state(fn (ExchangeMetal $record, $livewire) => $weight($record, $livewire, 'tpweightin', 'in_p')),
                // a badge per metal for an exchange of several metals, coloured by its own sign
                TextColumn::make('pure_diff')->label('Pure in/out difference')->badge()->size('lg')
                    ->state(fn (ExchangeMetal $record, $livewire) => self::difference($record, $livewire, $weightAccuracy))
                    ->color(fn ($state) => preg_match('/(^|\s)-\d/', (string) $state) ? 'danger' : (str_contains((string) $state, '+') ? 'info' : 'gray')),
                LegacyList::barcodingStatusColumn(self::IN_TYPE),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
                LegacyList::timestampColumn('created_at', 'Created'),
                LegacyList::timestampColumn('edited_at', 'Edited'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                // the exchanges with a line of that metal (only the metals the user's branch trades)
                SelectFilter::make('metal')->label('Metal')
                    ->options(fn () => MetalListing::options(Legacy::sessionBranch()))
                    ->visible(fn () => self::showsMetals())
                    ->query(fn (Builder $query, array $data) => is_numeric($data['value'] ?? null)
                        ? $query->whereIn('id', Metal::whereItemMetal(DB::table('tbl_exchange_metal_details')->select('exchange_metal_id'), (int) $data['value']))
                        : $query),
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
