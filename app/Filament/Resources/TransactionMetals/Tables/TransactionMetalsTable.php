<?php

namespace App\Filament\Resources\TransactionMetals\Tables;

use App\Filament\Resources\Support\LegacyList;
use App\Filament\Resources\TransactionMetals\Actions\TransactionMetalActions;
use App\Filament\Resources\TransactionMetals\Schemas\TransactionMetalForm;
use App\Models\TransactionMetalMain;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalListing;
use App\Support\MetalTransactionKind;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Metal Transactions > View Transactions" (legacy viewtransactionsm.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch, newest id first;
 *  - quantity / weights / created / edited aggregated from tbl_transaction_metal;
 *  - Print (voucherm) only when there is no "to party";
 *  - "To Party" shows "-" when 0;
 *  - delete = ajaxdelete type 11 (reverses non-barcode stock per line, never for a P2P).
 *
 * A P2P (App\Support\MetalTransactionKind) shows a "P2P" badge instead of Pay / Receive and its
 * From Party / To Party whatever type it was stored with.
 *
 * The legacy page computed a $disabled flag for party-to-party transfers but never
 * applied it to the buttons, so Edit / Delete stay enabled here too.
 *
 * Added with the metal types (App\Support\MetalListing), when the branch trades more than one metal:
 * a Metal column (the metals of the voucher's lines' items), a Metal filter (the vouchers with a line
 * of that metal, their quantity and weights that metal's part only), and a voucher of several metals
 * shows each metal with its own quantity / weights. One metal: as before.
 */
class TransactionMetalsTable
{
    /** sum(quantity/gweight/pweight), min(created_at), max(edited_at) of the lines. */
    public static function detail(TransactionMetalMain $record): object
    {
        static $cache = [];

        return $cache[$record->id] ??= DB::table('tbl_transaction_metal')
            ->where('transaction_metal_id', $record->id)
            ->selectRaw('sum(quantity) as tqty, sum(gweight) as tgweight, sum(pweight) as tpweight, min(created_at) as created_at, max(edited_at) as edited_at')
            ->first();
    }

    /** The voucher's quantity / weights per metal of its lines' items (MetalListing::lineSums()). */
    public static function metalLines(TransactionMetalMain $record): array
    {
        static $cache = [];

        return $cache[$record->id] ??= MetalListing::lineSums('tbl_transaction_metal', 'transaction_metal_id', [$record->id], ['quantity', 'gweight', 'pweight'])[(int) $record->id] ?? [];
    }

    /** Whether the list shows the metals (the branch trades more than one). */
    public static function showsMetals(): bool
    {
        return MetalListing::options(Legacy::sessionBranch()) !== [];
    }

    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $grams = fn ($v) => new HtmlString(number_format((float) $v, $weightAccuracy).' <b>g</b>');
        $gramsHtml = fn (float $v) => number_format($v, $weightAccuracy).' <b>g</b>';
        $pieces = fn (float $v) => e(rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.')).' <b>Pc(s)</b>';
        // several metals: each with its own figure; the Metal filter: that metal's part
        $split = fn (TransactionMetalMain $record, $livewire, string $column, int $accuracy, callable $format) => new HtmlString(
            MetalListing::cell(self::metalLines($record), $column, $accuracy, MetalListing::filtered($livewire), $format)
        );

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('id', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Transaction ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('transactionrefnumber')->label('Transaction Ref')->searchable(),
                TextColumn::make('type')->label('Type')->badge()
                    ->state(fn (TransactionMetalMain $record) => MetalTransactionKind::of($record) === MetalTransactionKind::P2P
                        ? 'P2P' : (TransactionMetalForm::TYPES[(int) $record->type] ?? ''))
                    ->color(fn ($state) => match ($state) { 'P2P' => 'info', 'Pay' => 'danger', default => 'success' }),
                TextColumn::make('party')->label('Party / From')
                    ->state(fn (TransactionMetalMain $record) => fetchpartyname(MetalTransactionKind::partiesOf($record)[0])),
                TextColumn::make('to_party')->label('To Party')
                    ->state(fn (TransactionMetalMain $record) => ($to = MetalTransactionKind::partiesOf($record)[1]) !== 0 ? fetchpartyname($to) : '-'),
                TextColumn::make('metal')->label('Metal')
                    ->visible(fn () => self::showsMetals())
                    ->state(fn (TransactionMetalMain $record, $livewire) => ($only = MetalListing::filtered($livewire)) !== null
                        ? Metal::label($only)
                        : MetalListing::names(self::metalLines($record))),
                TextColumn::make('tqty')->label('Quantity')->html()
                    ->state(fn (TransactionMetalMain $record, $livewire) => self::showsMetals()
                        ? $split($record, $livewire, 'quantity', 0, $pieces)
                        : new HtmlString(e((string) (self::detail($record)->tqty ?? '')).' <b>Pc(s)</b>')),
                TextColumn::make('tgweight')->label('G.Weight')->html()
                    ->state(fn (TransactionMetalMain $record, $livewire) => self::showsMetals()
                        ? $split($record, $livewire, 'gweight', $weightAccuracy, $gramsHtml)
                        : $grams(self::detail($record)->tgweight ?? 0)),
                TextColumn::make('tpweight')->label('P.Weight')->html()
                    ->state(fn (TransactionMetalMain $record, $livewire) => self::showsMetals()
                        ? $split($record, $livewire, 'pweight', $weightAccuracy, $gramsHtml)
                        : $grams(self::detail($record)->tpweight ?? 0)),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::branchColumn(),
                TextColumn::make('created')->label('Created')
                    ->state(fn (TransactionMetalMain $record) => LegacyList::fmtDate(self::detail($record)->created_at ?? null, 'd/m/Y H:i') ?: '-'),
                TextColumn::make('edited')->label('Edited')->color('danger')
                    ->state(fn (TransactionMetalMain $record) => LegacyList::fmtDate(self::detail($record)->edited_at ?? null, 'd/m/Y H:i') ?: '-'),
                LegacyList::attachmentColumn('transactionsm'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                SelectFilter::make('kind')->label('Kind')->options(MetalTransactionKind::OPTIONS)
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        MetalTransactionKind::NORMAL => $query->where('to_party', 0),
                        MetalTransactionKind::P2P => $query->where('to_party', '<>', 0),
                        default => $query,
                    }),
                // the vouchers with a line of that metal (only the metals the user's branch trades)
                SelectFilter::make('metal')->label('Metal')
                    ->options(fn () => MetalListing::options(Legacy::sessionBranch()))
                    ->visible(fn () => self::showsMetals())
                    ->query(fn (Builder $query, array $data) => is_numeric($data['value'] ?? null)
                        ? $query->whereIn('id', Metal::whereItemMetal(DB::table('tbl_transaction_metal')->select('transaction_metal_id'), (int) $data['value']))
                        : $query),
                // Pay / Receive only means something for a normal transaction.
                SelectFilter::make('type')->label('Type')->options(TransactionMetalForm::TYPES)
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->where('type', (int) $data['value'])->where('to_party', 0)
                        : $query),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (TransactionMetalMain $record) => \App\Filament\Resources\TransactionMetalAudits\TransactionMetalAuditResource::urlForDocument((int) $record->id), 'info', \Filament\Support\Icons\Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                LegacyList::printLink(fn (TransactionMetalMain $record) => url('/admin/print/voucher-metal/'.$record->id))
                    ->visible(fn (TransactionMetalMain $record) => (int) $record->to_party === 0),
                ViewAction::make()->color('info'),
                TransactionMetalActions::edit(),
                LegacyList::deleteAction(LegacyDeleter::TRANSACTION_METAL, 'transaction'),
            ]);
    }
}
