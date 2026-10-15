<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Filament\Resources\Loans\Schemas\LoanForm;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Models\Loan;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** enterloan.php (POST saveenterloan) */
class CreateLoan extends CreateRecord
{
    use GuardsClosingDateOnCreate;

    protected static string $resource = LoanResource::class;

    protected static ?string $title = 'Enter Loan';

    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data) {
            $id = DB::table('tbl_loan')->insertGetId(LoanForm::normalize($data) + [
                'creator' => Legacy::userId(),
                // legacy omitted status / end_date / interest_amount (MySQL defaults)
                'status' => 0,
            ]);

            return Loan::query()->findOrFail($id);
        });
    }

    /** Legacy redirected to viewloans.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
