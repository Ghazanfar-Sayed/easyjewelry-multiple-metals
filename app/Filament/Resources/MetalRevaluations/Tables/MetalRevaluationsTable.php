<?php

namespace App\Filament\Resources\MetalRevaluations\Tables;

use App\Filament\Resources\MetalRevaluationAudits\MetalRevaluationAuditResource;
use App\Filament\Resources\Support\LegacyList;
use App\Models\MetalRevaluation;
use App\Services\Deletion\LegacyDeleter;
use App\Services\MetalRevaluationWriter as W;
use App\Support\Legacy;
use App\Support\Metal;
use App\Support\MetalDocumentSplit;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * "Metal Revaluations > View Revaluations".
 *
 * Only a DRAFT offers Delete: a posted revaluation has moved stock and is corrected by entering
 * another revaluation, never by rewriting or removing the record of what was done.
 *
 * Added with the metal types (App\Support\MetalDocumentSplit), for a branch that trades more than one
 * metal only: a Metal column (a revaluation of several metals shows each with its new gross weight, and
 * its weight columns per metal) and a Metal filter (the revaluations holding that metal, their weights
 * and amount difference that metal's part only).
 */
class MetalRevaluationsTable
{
    public const SPLIT_COLUMNS = ['old_gweight', 'new_gweight', 'weight_difference', 'amount_difference'];

    /** The metal the Metal filter is set to (null = every metal, or a branch trading one metal). */
    public static function filteredMetal(mixed $livewire): ?int
    {
        $branch = Legacy::sessionBranch();

        if (! MetalDocumentSplit::shown($branch) || ! method_exists($livewire, 'getTableFilterState')) {
            return null;
        }

        return MetalDocumentSplit::pick($livewire->getTableFilterState('metal')['value'] ?? null, $branch);
    }

    public static function configure(Table $table): Table
    {
        $weightAccuracy = (int) cfg('weight_accuracy');
        $amountAccuracy = (int) cfg('amount_accuracy');

        $grams = fn (float $v) => new HtmlString(number_format($v, $weightAccuracy).' <b>g</b>');
        $signed = fn (float $v, int $acc) => ($v > 0 ? '+' : '').number_format($v, $acc);
        $colour = fn (float $v) => $v < 0 ? 'danger' : ($v > 0 ? 'info' : 'gray');

        $showMetals = MetalDocumentSplit::shown(Legacy::sessionBranch());
        // each revaluation's lines per metal, read once per row and render
        $memo = [];
        $split = function (MetalRevaluation $record) use (&$memo, $showMetals): array {
            if (! $showMetals) {
                return [];
            }

            return $memo[$record->id] ??= MetalDocumentSplit::sums('tbl_metal_revaluation_details', 'revaluation_id', self::SPLIT_COLUMNS, [(int) $record->id])[(int) $record->id] ?? [];
        };
        // a column's value: the filtered metal's part, or the stored header total
        $value = function (MetalRevaluation $record, $livewire, string $column) use ($split): float {
            $metal = self::filteredMetal($livewire);

            return $metal !== null ? (float) ($split($record)[$metal][$column] ?? 0) : (float) $record->{$column};
        };
        // several metals and no filter: each metal with its own weight
        $mixed = fn (MetalRevaluation $record, $livewire) => self::filteredMetal($livewire) === null && count($split($record)) > 1;

        // a document may now hold barcoded lines, non-barcoded lines or both
        $kinds = fn (MetalRevaluation $record) => match (true) {
            (int) $record->barcode_lines > 0 && (int) $record->nonbarcode_lines > 0 => 'Mixed',
            (int) $record->nonbarcode_lines > 0 => 'Non-barcodes',
            (int) $record->barcode_lines > 0 => 'Barcodes',
            default => '',
        };

        return $table
            // the two counts come from the list query itself, so the "Kinds" column costs no query per row
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query->withCount([
                'details as barcode_lines' => fn (Builder $q) => $q->where('barcodeable', W::KIND_BARCODE),
                'details as nonbarcode_lines' => fn (Builder $q) => $q->where('barcodeable', W::KIND_NONBARCODE),
            ]), 'branch', Legacy::sessionBranch()))
            // edited_at is nullable on this table, so the id is the reliable "newest first"
            ->defaultSort('id', 'desc')
            ->striped()
            ->columns([
                LegacyList::dateColumn(),
                TextColumn::make('id')->label('Revaluation ID')->sortable()->searchable()->weight('bold'),
                TextColumn::make('reference')->label('Reference')->searchable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (MetalRevaluation $record) => $record->isPosted() ? 'Posted' : 'Draft')
                    ->color(fn (MetalRevaluation $record) => $record->isPosted() ? 'success' : 'warning'),
                TextColumn::make('line_count')->label('Rows')->sortable(),
                TextColumn::make('kinds')->label('Kinds')->badge()
                    ->state(fn (MetalRevaluation $record) => $kinds($record))
                    ->color(fn (MetalRevaluation $record) => match ($kinds($record)) {
                        'Mixed' => 'primary',
                        'Non-barcodes' => 'gray',
                        default => 'info',
                    }),
                // the metals of the revaluation's lines; several: each with its new gross weight
                TextColumn::make('metal')->label('Metal')
                    ->visible($showMetals)
                    ->state(function (MetalRevaluation $record, $livewire) use ($split, $mixed, $weightAccuracy) {
                        if (($metal = self::filteredMetal($livewire)) !== null) {
                            return Metal::label($metal);
                        }

                        return $mixed($record, $livewire)
                            ? MetalDocumentSplit::format($split($record), 'new_gweight', $weightAccuracy)
                            : MetalDocumentSplit::names($split($record));
                    }),
                TextColumn::make('old_gweight')->label('Old G.Weight (g)')->html()
                    ->state(fn (MetalRevaluation $record, $livewire) => $mixed($record, $livewire)
                        ? e(MetalDocumentSplit::format($split($record), 'old_gweight', $weightAccuracy))
                        : $grams($value($record, $livewire, 'old_gweight'))),
                TextColumn::make('new_gweight')->label('New G.Weight (g)')->html()
                    ->state(fn (MetalRevaluation $record, $livewire) => $mixed($record, $livewire)
                        ? e(MetalDocumentSplit::format($split($record), 'new_gweight', $weightAccuracy))
                        : $grams($value($record, $livewire, 'new_gweight'))),
                TextColumn::make('weight_difference')->label('Weight difference')->badge()->size('lg')->sortable()
                    ->state(fn (MetalRevaluation $record, $livewire) => $mixed($record, $livewire)
                        ? MetalDocumentSplit::format($split($record), 'weight_difference', $weightAccuracy, 'g', true)
                        : $signed($value($record, $livewire, 'weight_difference'), $weightAccuracy).' g')
                    ->color(fn (MetalRevaluation $record, $livewire) => $colour($value($record, $livewire, 'weight_difference'))),
                TextColumn::make('amount_difference')->label('Amount difference')->badge()->size('lg')->sortable()
                    ->state(fn (MetalRevaluation $record, $livewire) => $signed($value($record, $livewire, 'amount_difference'), $amountAccuracy))
                    ->color(fn (MetalRevaluation $record, $livewire) => $colour($value($record, $livewire, 'amount_difference'))),
                LegacyList::userColumn('creator', 'Creator'),
                LegacyList::userColumn('posted_by', 'Posted by'),
                LegacyList::branchColumn(),
                LegacyList::timestampColumn('created_at', 'Created'),
                LegacyList::timestampColumn('posted_at', 'Posted'),
            ])
            ->filters([
                LegacyList::branchFilter(),
                LegacyList::dateRangeFilter(),
                // the revaluations holding a line of that metal (only the metals the branch trades)
                SelectFilter::make('metal')
                    ->label('Metal')
                    ->options(fn () => Metal::options(Legacy::sessionBranch()))
                    ->visible($showMetals)
                    ->query(function (Builder $query, array $data) {
                        if (($metal = MetalDocumentSplit::pick($data['value'] ?? null, Legacy::sessionBranch())) !== null) {
                            $query->whereIn('tbl_metal_revaluation.id', MetalDocumentSplit::documentsWith('tbl_metal_revaluation_details', 'revaluation_id', $metal));
                        }
                    }),
            ])
            ->recordActions([
                LegacyList::link('log', 'Log', fn (MetalRevaluation $record) => MetalRevaluationAuditResource::urlForDocument((int) $record->id), 'info', Heroicon::OutlinedClock)
                    ->visible(Legacy::role() === 1),
                ViewAction::make()->color('info'),
                LegacyList::deleteAction(LegacyDeleter::METAL_REVALUATION, 'draft')
                    ->visible(fn (MetalRevaluation $record) => ! $record->isPosted())
                    ->tooltip('Only a draft can be deleted'),
            ]);
    }

    /** Kept next to the table so the view page and the table agree on the wording. */
    public static function postedTooltip(): string
    {
        return 'A posted revaluation cannot be changed — enter a new revaluation to correct it';
    }
}
