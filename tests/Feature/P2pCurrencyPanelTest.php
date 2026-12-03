<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\PartyStatement;
use App\Filament\Resources\TransactionCurrencies\Actions\TransactionCurrencyActions;
use App\Filament\Resources\TransactionCurrencies\Pages\ListTransactionCurrencies;
use App\Filament\Resources\TransactionCurrencies\Pages\ViewTransactionCurrency;
use App\Filament\Resources\TransactionCurrencies\TransactionCurrencyResource;
use App\Models\TransactionCurrency;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * P2P currency transactions in the panel (App\Support\CurrencyTransactionKind): the Kind of the Enter /
 * Edit Currency Transaction modal, From Party -> To Party with a rate / To amount when the currencies
 * differ, the list's P2P badge and From -> To, the view page and the print voucher.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing APP_CONFIG_CACHE=bootstrap/cache/none.php vendor/bin/phpunit --no-configuration tests/Feature/P2pCurrencyPanelTest.php
 */
class P2pCurrencyPanelTest extends TestCase
{
    private const BRANCH = 1;

    protected User $admin;

    protected int $from = 0;

    protected int $to = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        config(['cache.default' => 'array']);

        $this->admin = User::query()->where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        [$this->from, $this->to] = DB::table('tbl_party')->where('branch', self::BRANCH)->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();
        DB::table('tbl_party')->whereIn('id', [$this->from, $this->to])->update(['currency' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    /** A second currency (USD at 3.6725 AED) for the To party. */
    private function toPartyInUsd(): int
    {
        $usd = (int) DB::table('tbl_currency')->insertGetId(['currency_abbreviation' => 'USX', 'exchange_rate' => 3.6725, 'primary_currency' => 0]);
        DB::table('tbl_party')->where('id', $this->to)->update(['currency' => $usd]);

        return $usd;
    }

    private function p2pData(array $overrides = []): array
    {
        return array_merge([
            'kind' => 'p2p',
            'branch' => self::BRANCH,
            'transactionrefnumber' => 'P2P-CUR',
            'date' => date('Y-m-d'),
            'party' => $this->from,
            'to_party' => $this->to,
            'amount' => 250,
            'memo' => 'p2p currency test',
        ], $overrides);
    }

    private function createP2p(array $data)
    {
        return Livewire::test(ListTransactionCurrencies::class)
            ->callAction('createP2p', $data, ['branch' => self::BRANCH]);
    }

    private function last(): object
    {
        return DB::table('tbl_transaction_currency')->where('memo', 'p2p currency test')->orderByDesc('id')->first();
    }

    public function test_a_same_currency_p2p_is_stored_from_to_with_the_amount_on_both_sides(): void
    {
        $this->createP2p($this->p2pData())->assertHasNoFormErrors();

        $row = $this->last();
        $this->assertSame([2, $this->from, $this->to, 1], [(int) $row->type, (int) $row->party, (int) $row->to_party, (int) $row->currency]);
        $this->assertEqualsWithDelta(250.0, (float) $row->amount, 1e-9);
        $this->assertEqualsWithDelta(250.0, (float) $row->to_amount, 1e-9);
        $this->assertSame([0, 0, ''], [(int) $row->method, (int) $row->bank_account, (string) $row->chequenumber]);
    }

    public function test_a_cross_currency_p2p_keeps_the_typed_to_amount(): void
    {
        $this->toPartyInUsd();

        $this->createP2p($this->p2pData(['amount' => 367.25, 'to_amount' => 100]))->assertHasNoFormErrors();

        $row = $this->last();
        $this->assertSame(1, (int) $row->currency);
        $this->assertEqualsWithDelta(367.25, (float) $row->amount, 1e-9);
        $this->assertEqualsWithDelta(100.0, (float) $row->to_amount, 1e-9);
    }

    public function test_a_cross_currency_p2p_takes_the_to_amount_from_the_rate(): void
    {
        $this->toPartyInUsd();

        $this->createP2p($this->p2pData(['amount' => 200, 'p2p_rate' => 0.5]))->assertHasNoFormErrors();

        $this->assertEqualsWithDelta(100.0, (float) $this->last()->to_amount, 1e-9);
    }

    public function test_the_to_party_preset_brings_the_default_rate(): void
    {
        $this->toPartyInUsd();

        Livewire::test(ListTransactionCurrencies::class)
            ->mountAction('createP2p', ['branch' => self::BRANCH])
            ->fillForm(['party' => $this->from, 'to_party' => $this->to, 'amount' => 367.25])
            ->assertSchemaStateSet(['kind' => 'p2p', 'to_currency' => DB::table('tbl_party')->where('id', $this->to)->value('currency'), 'to_amount' => 100.0]);
    }

    public function test_a_p2p_from_and_to_the_same_party_is_refused(): void
    {
        $before = DB::table('tbl_transaction_currency')->count();

        $this->createP2p($this->p2pData(['to_party' => $this->from]))->assertHasFormErrors(['to_party']);

        $this->assertSame($before, DB::table('tbl_transaction_currency')->count());
    }

    public function test_a_p2p_is_edited_as_a_p2p(): void
    {
        $record = TransactionCurrencyActions::store($this->p2pData());

        Livewire::test(ListTransactionCurrencies::class)
            ->mountAction(TestAction::make('edit')->table($record->getKey()))
            ->assertSchemaStateSet(['kind' => 'p2p', 'party' => $this->from, 'to_party' => $this->to])
            ->fillForm(['amount' => 400])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $row = DB::table('tbl_transaction_currency')->where('id', $record->getKey())->first();
        $this->assertSame([2, $this->from, $this->to], [(int) $row->type, (int) $row->party, (int) $row->to_party]);
        $this->assertEqualsWithDelta(400.0, (float) $row->amount, 1e-9);
        $this->assertEqualsWithDelta(400.0, (float) $row->to_amount, 1e-9);
    }

    public function test_the_list_shows_the_p2p_badge_and_from_to(): void
    {
        $record = TransactionCurrencyActions::store($this->p2pData());
        $label = fetchpartyname($this->from).' → '.fetchpartyname($this->to);

        Livewire::test(ListTransactionCurrencies::class)
            ->filterTable('kind', 'p2p')
            ->assertCanSeeTableRecords([TransactionCurrency::find($record->getKey())])
            ->assertTableColumnStateSet('type', 'P2P', $record->getKey())
            ->assertTableColumnStateSet('party', $label, $record->getKey());

        $this->get(TransactionCurrencyResource::getUrl('index'))->assertOk()->assertSee('P2P Currency Transaction');
    }

    public function test_the_view_page_print_and_statement_show_both_parties(): void
    {
        $this->toPartyInUsd();
        $record = TransactionCurrencyActions::store($this->p2pData(['amount' => 367.25, 'to_amount' => 100]));
        $fromName = (string) fetchpartyname($this->from);
        $toName = (string) fetchpartyname($this->to);

        Livewire::test(ViewTransactionCurrency::class, ['record' => $record->getKey()])
            ->assertOk()
            ->assertSeeInOrder(['From Party', $fromName, 'To Party', $toName])
            ->assertSee('To Amount')
            ->assertSee('USX');

        $this->get('/admin/print/voucher-currency/'.$record->getKey())->assertOk()
            ->assertSee('P2P Voucher')->assertSee('P2P-'.$record->getKey())->assertSee('100.00 USX')
            ->assertSee((string) DB::table('tbl_party')->where('id', $this->to)->value('party_name'));

        // panel Party Statement: From "P2P to <To>" credited the amount, To "P2P from <From>" debited the To amount
        $row = fn (int $party, string $type) => collect(PartyStatement::build($party, null, null)['rows'])->firstWhere('type', $type);
        $this->assertEqualsWithDelta(367.25, (float) ($row($this->from, 'P2P to '.$toName)['currency_credit'] ?? 0), 1e-9);
        $this->assertEqualsWithDelta(100.0, (float) ($row($this->to, 'P2P from '.$fromName)['currency_debit'] ?? 0), 1e-9);
    }
}
