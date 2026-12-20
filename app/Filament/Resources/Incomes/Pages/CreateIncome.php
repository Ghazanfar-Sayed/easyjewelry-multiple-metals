<?php

namespace App\Filament\Resources\Incomes\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Incomes\IncomeResource;
use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Support\ChoosesBranchFirst;
use App\Filament\Support\ExpenseMath;
use App\Filament\Support\GuardsClosingDateOnCreate;
use App\Filament\Support\SavesAndNew;
use App\Models\IncomeMain;
use App\Support\IncomeDocument;
use App\Support\Legacy;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * "Enter Income" (the panel twin of the Classic /enterincome, EnterincomeController::store()).
 */
class CreateIncome extends CreateRecord
{
    use ChoosesBranchFirst;
    use GuardsClosingDateOnCreate;
    use SavesAndNew; // PORT-ERA ADDITION: Save & Close / Save & New
    use ShowsPartyBalance;

    protected static string $resource = IncomeResource::class;

    /** The party balance widget (ShowsPartyBalance): the party may be a customer or a supplier. */
    protected function partyBalanceRole(): string
    {
        return 'party';
    }

    protected static ?string $title = 'Enter Income';

    /** The Classic page opens the saved document (with its Print). */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return IncomeDocument::number((int) $this->getRecord()?->getKey()).' saved';
    }

    /** Save & New keeps the branch and the currency with its rate (the Classic ?branch= / ?currency=). */
    protected function preserveFormDataWhenCreatingAnother(array $data): array
    {
        return array_intersect_key($data, array_flip(['branch', 'currency', 'exchangerate']));
    }

    /** validatepermission() + IncomeDocument::error(): the server checks the document again. */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (ExpenseResource::branchForbidden($data['branch'] ?? null)) {
            Notification::make()->danger()->title('You cannot enter income documents for another branch')->send();
            $this->halt();
        }

        if (($error = self::documentError($data)) !== null) {
            Notification::make()->danger()->title('Please try again !')->body($error)->send();
            $this->halt();
        }

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $id = IncomeDocument::save(self::header($data, (int) $data['branch']), self::lines($data), Legacy::userId());

        return IncomeMain::query()->findOrFail($id);
    }

    /** Why the form state cannot be saved (Classic: "Choose the branch first." / IncomeDocument::error()), or null. */
    public static function documentError(array $data, ?int $branch = null): ?string
    {
        if (($branch ?? (int) ($data['branch'] ?? 0)) <= 0) {
            return 'Choose the branch first.';
        }

        return IncomeDocument::error($data['party'] ?? null, self::lines($data));
    }

    /**
     * The header IncomeDocument::save() takes, from the form state (shared with EditIncome).
     *
     * @return array{date: string, party: int, direction: int, currency: int, exchangerate: float, reference: string, memo: string, branch: int}
     */
    public static function header(array $data, int $branch): array
    {
        return [
            'date' => (string) todbdate($data['date'] ?? null),
            'party' => (int) ($data['party'] ?? 0),
            'direction' => IncomeDocument::direction($data['direction'] ?? null),
            'currency' => (int) ($data['currency'] ?? 1),
            'exchangerate' => ExpenseMath::toFloat($data['exchangerate'] ?? 1),
            'reference' => (string) ($data['reference'] ?? ''),
            'memo' => (string) ($data['memo'] ?? ''),
            'branch' => $branch,
        ];
    }

    /**
     * The repeater rows as IncomeDocument lines (an empty row is skipped, as on the Classic form).
     *
     * @return list<array{account: int, memo: string, subtotal: float, vat_code: string}>
     */
    public static function lines(array $data): array
    {
        $rows = array_values((array) ($data['lines'] ?? []));

        return IncomeDocument::linesFrom(
            array_map(fn ($row) => $row['account'] ?? 0, $rows),
            array_map(fn ($row) => $row['memo'] ?? '', $rows),
            array_map(fn ($row) => $row['subtotal'] ?? 0, $rows),
            array_map(fn ($row) => $row['vat_code'] ?? IncomeDocument::DEFAULT_VAT_CODE, $rows),
        );
    }
}
