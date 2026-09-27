<?php

namespace App\Filament\Pages\LoanDashboard;

use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\LoanMath;
use App\Models\Loan;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/** dashboardloan.php upper table: every open loan (status 0). */
class OpenLoans extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Open Loans';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currency = (string) fetchcurrencyabb(1);

        return $table
            ->query(fn () => Loan::query()->where('status', 0))
            ->defaultSort('id')
            ->striped()
            ->paginated(false)
            ->columns([
                LegacyList::dateColumn(),
                LegacyList::partyColumn(),
                TextColumn::make('amount')->label('Amount')->html()
                    ->formatStateUsing(fn ($state) => LegacyList::amount($state, $amountAccuracy, $currency)),
                TextColumn::make('balance')->label('Balance')->html()
                    ->state(fn (Loan $record) => LegacyList::amount(
                        (float) $record->amount - (float) DB::table('tbl_loan_repayment')->where('loan_id', $record->id)->sum('amount'),
                        $amountAccuracy,
                        $currency
                    )),
                TextColumn::make('duration')->label('Duration')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(e((string) $state).' <b>Month(s)</b>')),
                TextColumn::make('mir')->label('MIR')->html()
                    ->formatStateUsing(fn ($state) => new HtmlString(e((string) $state).' <b>%</b>')),
                TextColumn::make('duedate')->label('Due Date')->weight('bold')->color('danger')
                    ->state(function (Loan $record) {
                        $ts = LoanMath::dueDate($record->date, $record->duration);

                        return $ts ? date('d/M/Y', $ts) : '';
                    }),
                TextColumn::make('interest')->label('Interest')->color('success')->html()
                    ->state(fn (Loan $record) => LegacyList::amount(LoanMath::interest($record->amount, $record->mir, $record->duration), $amountAccuracy, $currency)),
            ]);
    }
}
