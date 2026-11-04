<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\Loans\Schemas\LoanForm;
use App\Filament\Resources\Loans\Tables\LoansTable;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Filament\Support\LegacyActions;
use App\Services\Deletion\LegacyDeleter;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** editloan.php (POST saveenterloan, ?id=) */
class EditLoan extends EditRecord
{
    use GuardsEditConflict;
    use GuardsClosingDateOnEdit;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'loan';

    protected static string $resource = LoanResource::class;

    protected static ?string $title = 'Edit Loan';

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        DB::transaction(function () use ($record, $data) {
            DB::table('tbl_loan')->where('id', $record->id)->update(LoanForm::normalize($data));
        });

        return $record->refresh();
    }

    /** Legacy redirected to viewloans.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            LegacyActions::deleteAction(LegacyDeleter::LOAN, 'loan')
                ->disabled(fn ($record) => LoansTable::deleteLocked($record))
                ->successRedirectUrl($this->getResource()::getUrl('index')),
        ];
    }
}
