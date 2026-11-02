<?php

namespace App\Filament\Resources\Schemes\Pages;

use App\Filament\Resources\Schemes\SchemeResource;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Models\Scheme;
use App\Support\ClosingDate;
use App\Support\Legacy;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** createscheme.php (POST savecreatescheme) */
class CreateScheme extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;

    protected static string $resource = SchemeResource::class;

    protected static ?string $title = 'Create Scheme';

    /** Closing date: the scheme form names its branch createschemecbranch. */
    protected function closingChecks(array $state, array $stored): array
    {
        return ClosingDate::at($state['date'] ?? null, $state['createschemecbranch'] ?? null);
    }

    protected function handleRecordCreation(array $data): Model
    {
        $branch = (int) ($data['createschemecbranch'] ?? 0);

        // legacy: validatepermission($pdo, $sessionbranch, $branch)
        validatepermission(Legacy::sessionBranch(), $branch);

        return DB::transaction(function () use ($data, $branch) {
            $id = DB::table('tbl_scheme')->insertGetId([
                'date' => todbdate($data['date'] ?? null, date('Y-m-d')),
                'name' => (string) ($data['name'] ?? ''),
                'period' => (int) ($data['period'] ?? 0),
                'amount' => (float) ($data['amount'] ?? 0),
                'maxparticipants' => (int) ($data['maxparticipants'] ?? 0),
                'startdate' => todbdate($data['startdate'] ?? null, date('Y-m-d')),
                'creator' => Legacy::userId(),
                'branch' => $branch,
                // legacy omitted count (MySQL default 0)
                'count' => 0,
            ]);

            return Scheme::query()->findOrFail($id);
        });
    }

    /** Legacy redirected to viewschemes.php. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
