<?php

namespace App\Filament\Resources\FixMetals\Pages;

use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\FixMetals\Schemas\FixMetalForm;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\ReportsLedgerRefusal;
use App\Filament\Support\TransactionMath;
use App\Services\GoldLedger\GoldLedger;
use App\Support\GoldLedger\SourceType;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Fix Metal (legacy fixmetal.php, FixmetalController::store()).
 */
class CreateFixMetal extends CreateRecord
{
    use GuardsClosingDateOnCreate;
    use ReportsLedgerRefusal;

    protected static string $resource = FixMetalResource::class;

    protected static ?string $title = 'Fix Metal';

    public function canCreateAnother(): bool
    {
        return false;
    }

    /** Legacy redirected to viewfixings.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function handleRecordCreation(array $data): Model
    {
        abort_unless(TransactionMath::branchAllowed($data['branch'] ?? null), 403);

        return DB::transaction(function () use ($data) {
            DB::statement("SET time_zone = '+04:00'");

            $record = new ($this->getModel())(FixMetalForm::columns($data) + [
                'branch' => (int) $data['branch'],
                'creator' => Legacy::userId(),
            ]);
            $record->save();
            recordFixMetalAudit($record->getKey(), 'Added', Legacy::userId());

            GoldLedger::sync(SourceType::FIXING, (int) $record->getKey()); // gold ledger (README "Gold ledger")

            return $record;
        });
    }
}
