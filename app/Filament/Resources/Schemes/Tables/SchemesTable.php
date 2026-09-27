<?php

namespace App\Filament\Resources\Schemes\Tables;

use App\Filament\Resources\Schemes\SchemeResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\LegacyActions;
use App\Models\Scheme;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Scheme > View Schemes" (legacy viewschemes.php).
 *
 * Legacy rules reproduced:
 *  - rows scoped by branch;
 *  - status: Not Started (start date in the future), Finished (start + period months
 *    before today), otherwise Running;
 *  - participants = distinct tbl_scheme_details rows; running amount = payments of the
 *    participants still open (status 0); footer total of the running amounts;
 *  - Delete (ajaxdelete 26) disabled once the scheme has participants.
 */
class SchemesTable
{
    public static function status(Scheme $scheme): string
    {
        $start = strtotime((string) $scheme->startdate);
        if ($start === false) {
            return 'Running';
        }
        if ($start > strtotime('today')) {
            return 'Not Started';
        }
        if (strtotime('+'.(int) $scheme->period.' months', $start) < strtotime('today')) {
            return 'Finished';
        }

        return 'Running';
    }

    public static function participants(Scheme $scheme): int
    {
        return fetchschemeparticipant($scheme->id);
    }

    public static function runningAmount(Scheme $scheme): float
    {
        $total = 0.0;
        foreach (DB::table('tbl_scheme_details')->where('status', 0)->where('scheme_id', $scheme->id)->get() as $participant) {
            $total += (float) DB::table('tbl_transaction_currency')->where('schemedetailsidpaid', $participant->id)->sum('amount');
        }

        return $total;
    }

    public static function totalRunningAmount(): float
    {
        $total = 0.0;
        foreach (branch_scope(Scheme::query(), 'branch', Legacy::sessionBranch())->get() as $scheme) {
            $total += self::runningAmount($scheme);
        }

        return $total;
    }

    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currency = (string) fetchcurrencyabb(1);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => branch_scope($query, 'branch', Legacy::sessionBranch()))
            ->defaultSort('id', 'desc')
            ->striped()
            ->description(fn () => new HtmlString('Total running amount: <b>'.number_format(self::totalRunningAmount(), $amountAccuracy).' '.e($currency).'</b>'))
            ->columns([
                TextColumn::make('name')->label('Name')->weight('bold')->searchable()->sortable(),
                LegacyList::dateColumn('startdate', 'Start Date')->color(null),
                TextColumn::make('period')->label('Period')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(e((string) $state).' <b>Month(s)</b>')),
                TextColumn::make('amount')->label('Amount')->sortable()->html()
                    ->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, $currency)),
                TextColumn::make('maxparticipants')->label('Max Participants')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(e((string) $state).' <b>People</b>')),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (Scheme $record) => self::status($record))
                    ->color(fn ($state) => match ($state) { 'Not Started' => 'warning', 'Finished' => 'success', default => 'primary' }),
                TextColumn::make('participants')->label('Participants')->html()
                    ->state(fn (Scheme $record) => new HtmlString(self::participants($record).' <b>People</b>'))
                    ->url(fn (Scheme $record) => SchemeResource::getUrl('participants', ['record' => $record])),
                TextColumn::make('running_amount')->label('Total Running Amount')->html()
                    ->state(fn (Scheme $record) => LegacyList::amount(self::runningAmount($record), $amountAccuracy, $currency)),
                LegacyList::branchColumn()->toggleable(),
                LegacyList::userColumn('creator', 'Creator')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                LegacyList::branchFilter(),
            ])
            ->recordActions([
                Action::make('participants')
                    ->label('Participants')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (Scheme $record) => SchemeResource::getUrl('participants', ['record' => $record])),
                LegacyActions::deleteAction(LegacyDeleter::SCHEME, 'scheme')
                    ->disabled(fn (Scheme $record) => self::participants($record) > 0)
                    ->tooltip(fn (Scheme $record) => self::participants($record) > 0 ? 'Scheme has participants and cannot be deleted' : null),
            ]);
    }
}
