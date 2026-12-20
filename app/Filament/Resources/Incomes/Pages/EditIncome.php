<?php

namespace App\Filament\Resources\Incomes\Pages;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Incomes\IncomeResource;
use App\Filament\Resources\Invoices\Support\ShowsPartyBalance;
use App\Filament\Support\ExpenseMath;
use App\Filament\Support\GuardsClosingDateOnEdit;
use App\Filament\Support\GuardsEditConflict;
use App\Models\IncomeMain;
use App\Support\IncomeDocument;
use App\Support\Legacy;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * "Edit Income" (the panel twin of the Classic /editincome, EditincomeController::store()): the document
 * keeps its branch; edit lock + changed-meanwhile check (EditGuard 'income'), closing date / filed VAT.
 */
class EditIncome extends EditRecord
{
    use GuardsClosingDateOnEdit;
    use GuardsEditConflict;
    use ShowsPartyBalance;

    /** Closing date: the document kind of App\Support\ClosingDate::DOCUMENTS. */
    protected static string $closingDocument = 'income';

    protected static string $resource = IncomeResource::class;

    /** The party balance widget (ShowsPartyBalance): the party may be a customer or a supplier. */
    protected function partyBalanceRole(): string
    {
        return 'party';
    }

    /** validatepermission(): a branch user edits the documents of their own branch only. */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        abort_if(ExpenseResource::branchForbidden($this->getRecord()->branch), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Edit Income '.IncomeDocument::number((int) $this->getRecord()->getKey());
    }

    /** The Classic edit page opens the saved document. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }

    /** The stored header + one repeater row per tbl_income line. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['party'] = (int) ($data['party'] ?? 0) > 0 ? (int) $data['party'] : null;
        $data['direction'] = IncomeDocument::direction($data['direction'] ?? null);
        if (str_starts_with((string) ($data['date'] ?? ''), '0000-00-00')) {
            $data['date'] = null;
        }
        foreach (['subtotal', 'vat', 'total'] as $key) {
            $data[$key] = ExpenseMath::money($data[$key] ?? 0);
        }

        $data['lines'] = IncomeDocument::lines((int) $this->getRecord()->getKey())
            ->map(fn (object $line) => [
                'account' => (int) $line->account,
                'memo' => (string) $line->memo,
                'subtotal' => ExpenseMath::money($line->subtotal),
                'vat_code' => (string) $line->vat_code,
            ])
            ->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (($error = CreateIncome::documentError($data, (int) $this->getRecord()->branch)) !== null) {
            Notification::make()->danger()->title('Please try again !')->body($error)->send();
            $this->halt();
        }

        return $data;
    }

    /** IncomeDocument::save() over the same id: header replaced, lines written again, totals recomputed. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var IncomeMain $record */
        IncomeDocument::save(CreateIncome::header($data, (int) $record->branch), CreateIncome::lines($data), Legacy::userId(), (int) $record->getKey());

        return $record->refresh();
    }
}
