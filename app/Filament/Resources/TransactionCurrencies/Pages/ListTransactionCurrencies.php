<?php

namespace App\Filament\Resources\TransactionCurrencies\Pages;

use App\Filament\Resources\TransactionCurrencies\Actions\TransactionCurrencyActions;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Support\ChoosesBranchBeforeCreate;
use App\Services\Ai\AiDrafts;
use Filament\Resources\Pages\ListRecords;

class ListTransactionCurrencies extends ListRecords
{
    use ChoosesBranchBeforeCreate;

    protected static string $resource = TransactionCurrencyResource::class;

    /**
     * PORT-ERA ADDITION: ?ai_draft= (a receipt / payment the AI Assistant prepared) opens the Enter
     * Transaction modal at once, in the draft's branch, filled in for the user to check and save.
     */
    public function mount(): void
    {
        parent::mount();

        $uuid = request()->query('ai_draft');
        if (is_string($uuid) && ($draft = AiDrafts::find($uuid)) !== null && in_array($draft->kind, ['receive_money', 'pay_money'], true)) {
            $this->defaultAction = 'create';
            $this->defaultActionArguments = ['ai_draft' => $uuid, 'branch' => (int) $draft->branch];
        }
    }

    /** The legacy card-header "Enter Transaction" button (entertransactionc.php), as a modal. */
    protected function getHeaderActions(): array
    {
        return [
            TransactionCurrencyActions::create(),
        ];
    }
}
