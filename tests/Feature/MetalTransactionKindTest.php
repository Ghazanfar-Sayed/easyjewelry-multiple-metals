<?php

namespace Tests\Feature;

use App\Filament\Resources\TransactionMetals\Pages\ListTransactionMetals;
use App\Filament\Resources\TransactionMetals\Pages\ViewTransactionMetal;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Support\MetalTransactionKind;
use App\Support\VoidRegister;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The two kinds of metal transaction (App\Support\MetalTransactionKind): a normal one (company <-> party,
 * moves the non-barcoded stock) and a P2P one (From Party -> To Party, two different parties, stored as
 * type 2 / party = From, never moves the stock), in the classic controllers and the panel modals.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/MetalTransactionKindTest.php
 */
class MetalTransactionKindTest extends TestCase
{
    private const BRANCH = 1;

    protected User $admin;

    protected int $itemId = 0;

    protected int $from = 0;

    protected int $to = 0;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        $this->admin = User::query()->where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        [$this->from, $this->to] = DB::table('tbl_party')->where('branch', self::BRANCH)->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $this->itemId = (int) DB::table('tbl_item')->insertGetId([
            'karat' => '24',
            'item_code' => 'MTKIND'.uniqid(),
            'description' => 'Metal transaction kind test item',
            'standard_purity' => 0.995,
            'actual_purity' => 0.995,
            'barcodeable' => 2,
            'taxable' => 1,
        ]);

        DB::table('tbl_item_nonbarcode')->insert([
            'item_id' => $this->itemId, 'rem_qty' => 10, 'rem_gweight' => 100, 'rem_pweight' => 99.5,
            'unitmaking' => 0, 'branch' => self::BRANCH,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function stock(): array
    {
        $row = DB::table('tbl_item_nonbarcode')->where('item_id', $this->itemId)->where('branch', self::BRANCH)->first();

        return [(float) $row->rem_qty, (float) $row->rem_gweight, (float) $row->rem_pweight];
    }

    private function formData(array $overrides): array
    {
        return array_merge([
            'branch' => self::BRANCH,
            'transactionrefnumber' => 'MT-KIND',
            'metalozrate' => 2000,
            'metalgrate' => 236.5,
            'metalexchangerate' => 3.6725,
            'date' => date('Y-m-d'),
            'memo' => '',
            'items' => [['item_id' => $this->itemId, 'purity' => 0.995, 'quantity' => 1, 'gweight' => 10, 'pweight' => 9.95]],
        ], $overrides);
    }

    private function createInPanel(array $data)
    {
        Repeater::fake();

        return Livewire::test(ListTransactionMetals::class)
            ->callAction($data['kind'] === MetalTransactionKind::P2P ? 'createP2p' : 'create', $data, ['branch' => self::BRANCH]);
    }

    private function lastVoucher(): object
    {
        return DB::table('tbl_transaction_metal_main')->orderByDesc('id')->first();
    }

    /** An older P2P as the legacy form stored it: Pay, metal going to_party -> party. */
    private function legacyP2p(): int
    {
        $header = [
            'transactionrefnumber' => 'OLD-P2P', 'type' => 1, 'metalozrate' => 2000, 'metalgrate' => 236.5,
            'metalexchangerate' => 3.6725, 'date' => date('Y-m-d'), 'party' => $this->to, 'to_party' => $this->from,
            'memo' => '', 'branch' => self::BRANCH, 'creator' => (int) $this->admin->userid,
        ];
        $id = (int) DB::table('tbl_transaction_metal_main')->insertGetId($header);
        DB::table('tbl_transaction_metal')->insert($header + [
            'transaction_metal_id' => $id, 'item_id' => $this->itemId, 'purity' => 0.995, 'quantity' => 1,
            'gweight' => 10, 'pweight' => 9.95,
        ]);

        return $id;
    }

    // ----------------------------------------------------------------- helper

    public function test_the_kind_helper_maps_both_stored_orientations(): void
    {
        $this->assertSame([5, 7], MetalTransactionKind::fromTo(2, 5, 7));
        $this->assertSame([7, 5], MetalTransactionKind::fromTo(1, 5, 7));
        $this->assertSame(['type' => 2, 'party' => 5, 'to_party' => 7], MetalTransactionKind::p2pColumns(5, 7));
        $this->assertSame(['type' => 1, 'party' => 7, 'to_party' => 5], MetalTransactionKind::p2pColumns(5, 7, 1));
        $this->assertSame([5, 0], MetalTransactionKind::partiesOf(['type' => 1, 'party' => 5, 'to_party' => 0]));
        $this->assertSame(MetalTransactionKind::NORMAL, MetalTransactionKind::requested('anything'));
    }

    // ----------------------------------------------------------------- panel

    public function test_a_normal_pay_has_no_to_party_and_takes_the_stock_out(): void
    {
        $this->createInPanel($this->formData(['kind' => 'normal', 'type' => 1, 'party' => $this->from]))
            ->assertHasNoFormErrors();

        $voucher = $this->lastVoucher();
        $this->assertSame([1, $this->from, 0], [(int) $voucher->type, (int) $voucher->party, (int) $voucher->to_party]);
        $this->assertEqualsWithDelta([9.0, 90.0, 89.55], $this->stock(), 1e-9);
    }

    public function test_a_p2p_is_stored_from_to_as_receive_and_leaves_the_stock_alone(): void
    {
        $this->createInPanel($this->formData(['kind' => 'p2p', 'party' => $this->from, 'to_party' => $this->to]))
            ->assertHasNoFormErrors();

        $voucher = $this->lastVoucher();
        $this->assertSame([2, $this->from, $this->to], [(int) $voucher->type, (int) $voucher->party, (int) $voucher->to_party]);
        $this->assertSame(1, DB::table('tbl_transaction_metal')->where('transaction_metal_id', $voucher->id)->where('to_party', $this->to)->count());
        $this->assertEqualsWithDelta([10.0, 100.0, 99.5], $this->stock(), 1e-9);
    }

    public function test_a_p2p_from_and_to_the_same_party_is_refused(): void
    {
        $before = DB::table('tbl_transaction_metal_main')->count();

        $this->createInPanel($this->formData(['kind' => 'p2p', 'party' => $this->from, 'to_party' => $this->from]))
            ->assertHasFormErrors(['to_party']);

        $this->assertSame($before, DB::table('tbl_transaction_metal_main')->count());
    }

    public function test_an_older_p2p_is_edited_from_to_and_keeps_its_orientation_and_stock(): void
    {
        $id = $this->legacyP2p();

        Repeater::fake();
        Livewire::test(ListTransactionMetals::class)
            ->mountAction(TestAction::make('edit')->table($id))
            ->assertSchemaStateSet(['kind' => 'p2p', 'party' => $this->from, 'to_party' => $this->to])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $voucher = DB::table('tbl_transaction_metal_main')->where('id', $id)->first();
        $this->assertSame([1, $this->to, $this->from], [(int) $voucher->type, (int) $voucher->party, (int) $voucher->to_party]);
        $this->assertEqualsWithDelta([10.0, 100.0, 99.5], $this->stock(), 1e-9);
    }

    // ----------------------------------------------------------------- classic

    private function classicPost(array $fields)
    {
        return $this->post('/entertransactionm?branch='.self::BRANCH, $fields + [
            'saveentertransaction' => 1,
            'entertransactionmbranch' => self::BRANCH,
            'transactionrefnumber' => 'MT-KIND',
            'metalozrate' => 2000, 'metalgrate' => 236.5, 'metalexchangerate' => 3.6725,
            'date' => date('d/m/Y'),
            'memo' => '',
            'item_id' => ['0'.$this->itemId], 'productpurity' => [0.995], 'productqty' => [1],
            'productgweight' => [10], 'productpweight' => [9.95],
        ]);
    }

    public function test_classic_refuses_a_p2p_to_the_same_party(): void
    {
        $before = DB::table('tbl_transaction_metal_main')->count();

        $this->classicPost(['kind' => 'p2p', 'party' => $this->from, 'toparty' => $this->from])
            ->assertRedirect(url('/entertransactionm?branch='.self::BRANCH.'&kind=p2p'))
            ->assertSessionHas('swal');

        $this->assertSame($before, DB::table('tbl_transaction_metal_main')->count());
    }

    public function test_classic_p2p_is_stored_from_to_and_leaves_the_stock_alone(): void
    {
        $this->classicPost(['kind' => 'p2p', 'party' => $this->from, 'toparty' => $this->to])
            ->assertRedirect(url('/viewtransactionsm'));

        $voucher = $this->lastVoucher();
        $this->assertSame([2, $this->from, $this->to], [(int) $voucher->type, (int) $voucher->party, (int) $voucher->to_party]);
        $this->assertEqualsWithDelta([10.0, 100.0, 99.5], $this->stock(), 1e-9);
    }

    public function test_classic_normal_ignores_a_posted_to_party_and_moves_the_stock(): void
    {
        $this->classicPost(['kind' => 'normal', 'type' => 2, 'party' => $this->from, 'toparty' => $this->to]);

        $voucher = $this->lastVoucher();
        $this->assertSame([2, $this->from, 0], [(int) $voucher->type, (int) $voucher->party, (int) $voucher->to_party]);
        $this->assertEqualsWithDelta([11.0, 110.0, 109.45], $this->stock(), 1e-9);
    }

    public function test_classic_edit_page_shows_an_older_p2p_from_to(): void
    {
        $id = $this->legacyP2p();

        $this->get('/edittransactionm?id='.$id)
            ->assertOk()
            ->assertSee("setValue({$this->from});", false)
            ->assertSee("setValue({$this->to});", false);
    }

    public function test_every_page_renders_a_p2p_as_from_to(): void
    {
        $id = $this->legacyP2p();
        [$fromName, $toName] = [fetchpartyname($this->from), fetchpartyname($this->to)];

        $this->get('/entertransactionm?branch='.self::BRANCH.'&kind=p2p')->assertOk()
            ->assertSee('<option value="p2p" selected', false);
        $this->get('/viewtransactionsm')->assertOk()->assertSee('P2P')->assertSee('Enter P2P Transaction');
        $this->get('/viewtransactionm?id='.$id)->assertOk()->assertSee('From Party')
            ->assertSee("setValue({$this->from});", false)->assertSee("setValue({$this->to});", false);

        $this->get('/admin/transaction-metals')->assertOk()->assertSee('Enter P2P Transaction');
        Livewire::test(ListTransactionMetals::class)->mountAction('createP2p', ['branch' => self::BRANCH])
            ->assertSchemaStateSet(['kind' => 'p2p'])
            ->assertMountedActionModalSee('From Party');
        Livewire::test(ViewTransactionMetal::class, ['record' => $id])->mountAction('edit')
            ->assertSchemaStateSet(['kind' => 'p2p', 'party' => $this->from, 'to_party' => $this->to]);
        $this->get('/admin/transaction-metals/'.$id)->assertOk()
            ->assertSeeInOrder(['From Party', $fromName, 'To Party', $toName]);
    }

    // ----------------------------------------------------------------- delete

    public function test_deleting_a_p2p_does_not_touch_the_stock(): void
    {
        $id = $this->legacyP2p();

        VoidRegister::setReason('Entered twice');
        app(LegacyDeleter::class)->delete(LegacyDeleter::TRANSACTION_METAL, $id, (int) $this->admin->userid);

        $this->assertNull(DB::table('tbl_transaction_metal_main')->where('id', $id)->first());
        $this->assertEqualsWithDelta([10.0, 100.0, 99.5], $this->stock(), 1e-9);
    }
}
