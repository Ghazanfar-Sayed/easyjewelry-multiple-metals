<?php

namespace Tests\Feature;

use App\Filament\Pages\TransferMetal;
use App\Filament\Support\LegacyOptions;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Multiple Transfer Metal: which barcodes the classic modal offers, what the shared save does with
 * the ones that cannot go and what it tells the user, and the scan box of the Filament page.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/MultipleTransferMetalTest.php
 */
class MultipleTransferMetalTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branchA;

    private int $branchB;

    private int $item;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->firstOrFail());

        $this->branchA = $this->row('tbl_branch', ['name' => 'MT Branch A']);
        $this->branchB = $this->row('tbl_branch', ['name' => 'MT Branch B']);
        $this->item = $this->row('tbl_item', ['karat' => '18', 'item_code' => 'MT-ITEM', 'description' => 'MT item', 'standard_purity' => 0.75, 'actual_purity' => 0.75, 'barcodeable' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function barcode(string $code, ?int $branch = null, array $overrides = []): int
    {
        return $this->row('tbl_item_barcode', $overrides + [
            'item_id' => $this->item, 'barcode' => $code, 'in_type' => 4, 'in_ref_id' => 1, 'gweight' => 2, 'pweight' => 1.5, 'purity' => 0.75,
            'branch' => $branch ?? $this->branchA, 'available' => 0, 'layaway' => 0, 'soldtoshopify' => 0, 'description' => 'MT', 'remarks' => '',
            'location' => 0, 'gweighttag' => 0, 'unitmaking' => 3,
        ]);
    }

    /** The <select> of a global modal as a page serves it. */
    private function select(string $url, string $id): string
    {
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<select[^>]*id="'.$id.'"[^>]*>(.*?)<\/select>/s', $html, $match), $id.' on '.$url);

        return $match[1];
    }

    private function transfer(array $ids, int $to): TestResponse
    {
        return $this->from('/viewtransfersmt')->post('/modals/modaltransfermetalmultiple', [
            'transfermetalmultipledate' => '01/11/2026',
            'tobranchtransfermetalmultiple' => $to,
            'itemdetailsidtransfermetalmultiple' => $ids,
            'savetransfermetalmultiple' => 'savetransfermetalmultiple',
        ])->assertRedirect('/viewtransfersmt');
    }

    private function user(int $branch): User
    {
        $role = Role::create(['name' => 'MT test role', 'allowedurls' => 'viewtransfersmt.php,branch.php']);
        DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => 'transfer_metal.create']);

        return User::create([
            'username' => 'mt.test', 'useremail' => 'mt.test@example.com', 'password' => Hash::make('secret'), 'role' => $role->id, 'branch' => $branch,
            'deleted' => 0, 'last_activity' => now(), 'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }

    // ------------------------------------------------------------------ the list of the classic modal

    public function test_the_stock_page_of_a_branch_does_not_narrow_the_list(): void
    {
        $this->barcode('MT-IN-A', $this->branchA);
        $this->barcode('MT-IN-B', $this->branchB);

        foreach (['/branch?branch='.$this->branchB, '/branch?branch='.$this->branchA, '/dailyreport', '/viewtransfersmt'] as $url) {
            $options = $this->select($url, 'itemdetailsidtransfermetalmultiple');
            $this->assertStringContainsString('MT-IN-A', $options, $url);
            $this->assertStringContainsString('MT-IN-B', $options, $url);
        }
    }

    public function test_a_branch_user_is_offered_the_barcodes_of_their_branch_only(): void
    {
        $this->barcode('MT-IN-A', $this->branchA);
        $this->barcode('MT-IN-B', $this->branchB);

        $this->actingAs($this->user($this->branchA));
        $options = $this->select('/viewtransfersmt', 'itemdetailsidtransfermetalmultiple');

        $this->assertStringContainsString('MT-IN-A', $options);
        $this->assertStringNotContainsString('MT-IN-B', $options);
    }

    public function test_the_from_list_of_the_single_transfer_does_not_follow_the_page(): void
    {
        // /dailyreport sets $branch to the "branch" sentinel: it offered one blank branch instead of all
        $html = $this->get('/dailyreport')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<select[^>]*selectfromtransfermetal[^>]*>(.*?)<\/select>/s', $html, $match));

        $this->assertStringContainsString('MT Branch A', $match[1]);
        $this->assertStringContainsString('MT Branch B', $match[1]);
        $this->assertStringNotContainsString('value="branch"', $match[1]);
    }

    // ------------------------------------------------------------------ the save

    public function test_the_classic_modal_moves_every_barcode_and_says_so(): void
    {
        $one = $this->barcode('MT-ONE');
        $two = $this->barcode('MT-TWO');
        $stays = $this->barcode('MT-STAYS');

        $this->transfer([$one, $two], $this->branchB)->assertSessionHas('swal', fn (array $swal) => $swal['title'] === '2 barcode(s) transferred'
            && $swal['text'] === 'To MT Branch B.'
            && $swal['icon'] === 'success');

        foreach ([$one, $two] as $id) {
            $this->assertSame(1, (int) DB::table('tbl_item_barcode')->where('id', $id)->value('available'));
            $this->assertSame(5, (int) DB::table('tbl_item_barcode')->where('id', $id)->value('out_type'));
            $this->assertSame($this->branchB, (int) DB::table('tbl_transfer_metal')->where('item_details_id', $id)->value('to_branch'));
        }

        $arrived = DB::table('tbl_item_barcode')->whereIn('barcode', ['MT-ONE', 'MT-TWO'])->where('branch', $this->branchB)->get();
        $this->assertCount(2, $arrived);
        $this->assertSame([0, 0], $arrived->pluck('available')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([5, 5], $arrived->pluck('in_type')->map(fn ($v) => (int) $v)->all());
        $this->assertEqualsWithDelta(3.0, (float) $arrived->first()->unitmaking, 1e-9);

        $this->assertSame(0, (int) DB::table('tbl_item_barcode')->where('id', $stays)->value('available'));
    }

    public function test_a_barcode_already_in_the_destination_is_left_out_and_reported(): void
    {
        $here = $this->barcode('MT-HERE', $this->branchB);
        $moves = $this->barcode('MT-MOVES', $this->branchA);

        $this->transfer([$here, $moves], $this->branchB)->assertSessionHas('swal', fn (array $swal) => $swal['title'] === '1 barcode(s) transferred'
            && str_contains($swal['text'], 'Already in MT Branch B: MT-HERE.')
            && $swal['icon'] === 'warning');

        $this->assertSame(0, DB::table('tbl_transfer_metal')->where('item_details_id', $here)->count());
        $this->assertSame(0, (int) DB::table('tbl_item_barcode')->where('id', $here)->value('available'));
        $this->assertSame(1, DB::table('tbl_transfer_metal')->where('item_details_id', $moves)->count());
    }

    public function test_only_the_same_branch_transfers_nothing_and_says_so(): void
    {
        $here = $this->barcode('MT-HERE', $this->branchA);

        $this->transfer([$here], $this->branchA)->assertSessionHas('swal', fn (array $swal) => $swal['title'] === 'Nothing was transferred' && $swal['icon'] === 'error');

        $this->assertSame(0, DB::table('tbl_transfer_metal')->where('item_details_id', $here)->count());
    }

    public function test_a_barcode_gone_since_the_page_opened_is_reported(): void
    {
        $sold = $this->barcode('MT-SOLD', overrides: ['available' => 1]);
        $layaway = $this->barcode('MT-LAYAWAY', overrides: ['layaway' => 1]);
        $moves = $this->barcode('MT-MOVES');

        $this->transfer([$sold, $layaway, $moves, $moves], $this->branchB)->assertSessionHas('swal', fn (array $swal) => $swal['title'] === '1 barcode(s) transferred'
            && str_contains($swal['text'], 'Not in stock any more: MT-SOLD, MT-LAYAWAY.')
            && $swal['icon'] === 'warning');

        $this->assertSame(0, DB::table('tbl_transfer_metal')->whereIn('item_details_id', [$sold, $layaway])->count());
        $this->assertSame(1, DB::table('tbl_transfer_metal')->where('item_details_id', $moves)->count(), 'once, though it was posted twice');
    }

    public function test_the_filament_page_saves_the_same_way(): void
    {
        $here = $this->barcode('MT-HERE', $this->branchB);
        $moves = $this->barcode('MT-MOVES', $this->branchA);

        Livewire::test(TransferMetal::class)
            ->set('multiple.tobranchtransfermetalmultiple', $this->branchB)
            ->set('multiple.itemdetailsidtransfermetalmultiple', [(string) $here, (string) $moves])
            ->call('saveMultiple')
            ->assertHasNoErrors()
            ->assertNotified('1 barcode(s) transferred')
            ->assertSet('multiple.itemdetailsidtransfermetalmultiple', []);

        $this->assertSame(0, DB::table('tbl_transfer_metal')->where('item_details_id', $here)->count());
        $this->assertSame(1, DB::table('tbl_transfer_metal')->where('item_details_id', $moves)->count());
    }

    public function test_the_filament_page_keeps_the_list_when_nothing_went(): void
    {
        $here = $this->barcode('MT-HERE', $this->branchB);

        Livewire::test(TransferMetal::class)
            ->set('multiple.tobranchtransfermetalmultiple', $this->branchB)
            ->set('multiple.itemdetailsidtransfermetalmultiple', [(string) $here])
            ->call('saveMultiple')
            ->assertNotified('Nothing was transferred')
            ->assertSet('multiple.itemdetailsidtransfermetalmultiple', [(string) $here]);
    }

    // ------------------------------------------------------------------ the scan box

    public function test_the_scan_box_adds_each_barcode_as_it_is_read(): void
    {
        $one = $this->barcode('MT-ONE');
        $two = $this->barcode('MT-TWO', $this->branchB);

        Livewire::test(TransferMetal::class)
            ->call('scanBarcode', ' MT-ONE ')
            ->assertSet('multiple.itemdetailsidtransfermetalmultiple', [(string) $one])
            ->call('scanBarcode', 'mt-two')
            ->assertSet('multiple.itemdetailsidtransfermetalmultiple', [(string) $one, (string) $two])
            ->assertSee('4.000 g')
            ->assertSee('2 Pc(s)');
    }

    public function test_the_scan_box_refuses_what_cannot_be_transferred(): void
    {
        $one = $this->barcode('MT-ONE');
        $this->barcode('MT-LAYAWAY', overrides: ['layaway' => 1]);

        Livewire::test(TransferMetal::class)
            ->call('scanBarcode', 'MT-ONE')
            ->call('scanBarcode', 'MT-ONE')
            ->assertNotified('Barcode MT-ONE is already on the list')
            ->assertSet('multiple.itemdetailsidtransfermetalmultiple', [(string) $one])
            ->call('scanBarcode', 'MT-LAYAWAY')
            ->assertNotified('Barcode MT-LAYAWAY not found')
            ->call('scanBarcode', 'NO-SUCH-CODE')
            ->assertNotified('Barcode NO-SUCH-CODE not found')
            ->call('scanBarcode', '   ')
            ->assertSet('multiple.itemdetailsidtransfermetalmultiple', [(string) $one]);
    }

    public function test_a_branch_user_cannot_scan_another_branch(): void
    {
        $this->barcode('MT-IN-B', $this->branchB);
        $this->actingAs($this->user($this->branchA));

        Livewire::test(TransferMetal::class)
            ->call('scanBarcode', 'MT-IN-B')
            ->assertNotified('Barcode MT-IN-B not found');
    }

    public function test_the_search_puts_the_exact_barcode_first(): void
    {
        for ($i = 1; $i <= 55; $i++) {
            $this->barcode('77'.str_pad((string) $i, 3, '0', STR_PAD_LEFT));
        }
        $exact = $this->barcode('77');

        $found = LegacyOptions::searchAvailableBarcodes($this->branchA, '77');

        $this->assertCount(50, $found);
        $this->assertSame($exact, array_key_first($found), 'the 50 must not leave it out');
    }
}
