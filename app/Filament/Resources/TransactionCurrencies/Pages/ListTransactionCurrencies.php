<?php

namespace App\Filament\Resources\TransactionCurrencies\Pages;

use App\Filament\Resources\TransactionCurrencies\Actions\TransactionCurrencyActions;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Filament\Support\ChoosesBranchBeforeCreate;
use App\Services\Ai\AiDrafts;
use App\Support\CurrencyTransactionKind;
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

            return;
        }

        // ?kind=p2p (as the classic /entertransactionc?kind=p2p): the Enter P2P Transaction modal
        if (CurrencyTransactionKind::requested(request()->query('kind')) === CurrencyTransactionKind::P2P && blank($this->defaultAction)) {
            $this->defaultAction = 'createP2p';
        }
    }

    /** The legacy card-header "Enter Transaction" button (entertransactionc.php), plus its P2P preset, as modals. */
    protected function getHeaderActions(): array
    {
        return [
            TransactionCurrencyActions::create(CurrencyTransactionKind::P2P),
            TransactionCurrencyActions::create(),
        ];
    }
}
