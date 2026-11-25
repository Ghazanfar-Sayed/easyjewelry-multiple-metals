<?php

namespace Tests\Feature;

use App\Exceptions\ClosedPeriodException;
use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Resources\ExchangeMetals\ExchangeMetalResource;
use App\Filament\Resources\ExchangeMetals\Pages\CreateExchangeMetal;
use App\Filament\Resources\FixMetals\FixMetalResource;
use App\Filament\Resources\FixMetals\Pages\CreateFixMetal;
use App\Filament\Support\ExchangeMath;
use App\Filament\Support\TransactionMath;
use App\Models\Role;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use App\Support\SaveAndNew;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * PORT-ERA ADDITION: Save & Close / Save & New (App\Support\SaveAndNew, App\Filament\Support\SavesAndNew)
 * on Fix Metal (/fixmetal, the panel's Fix Metal page) and Exchange Metal (/exchangemetal, the panel's
 * Exchange Metal page).
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/SaveAndNewFixExchangeTest.php
 */
class SaveAndNewFixExchangeTest extends TestCase
{
    use InsertsLegacyRows;

    private int $branch;

    private int $party;

    private int $nonBarcodeItem;

    private int $barcodeItem;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        config(['cache.default' => 'array']);

        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->actingAs(User::where('role', Role::ADMIN)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $this->party = (int) DB::table('tbl_party')->where('branch', $this->branch)->where('currency', 1)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $this->party, 'the seeded branch needs a party in the base currency');
        $this->nonBarcodeItem = $this->row('tbl_item', ['karat' => '22K', 'item_code' => 'SNX-NB', 'description' => 'SNX loose gold', 'standard_purity' => 916, 'actual_purity' => 916, 'barcodeable' => 2, 'taxable' => 1]);
        $this->barcodeItem = $this->row('tbl_item', ['karat' => '22K', 'item_code' => 'SNX-RING', 'description' => 'SNX ring', 'standard_purity' => 916, 'actual_purity' => 916, 'barcodeable' => 1, 'taxable' => 1]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();

        parent::tearDown();
    }

    private function closePeriod(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => '12-31', 'closing_password' => '']);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();
    }

    // ---- Classic /fixmetal ----------------------------------------------------------------------

    private function fixing(string $memo, array $extra = []): array
    {
        return $extra + [
            'savefixmetal' => 1, 'typefixmetal' => 0, 'fixingrefnumber' => '', 'metalozrate' => 2000, 'metalgrate' => 236.2,
            'metalexchangerate' => 3.6725, 'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1,
            'exchangeratefixmetal' => 1, 'memo' => $memo, 'pweight' => 10, 'amount' => 2362, 'fixmetalbranch' => $this->branch,
        ];
    }

    public function test_classic_fixmetal_shows_both_buttons(): void
    {
        $this->get('/fixmetal?branch='.$this->branch)->assertOk()
            ->assertSee('id="savefixmetal" name="savefixmetal"', false)
            ->assertSee('id="savefixmetal_new" name="savefixmetal"', false)
            ->assertSee('Save &amp; New', false);
    }

    public function test_classic_fixmetal_save_and_close_goes_to_the_list(): void
    {
        $this->post('/fixmetal?branch='.$this->branch, $this->fixing('SNX close', [SaveAndNew::FIELD => SaveAndNew::CLOSE]))
            ->assertRedirect('/viewfixings')->assertSessionMissing(SaveAndNew::NOTICE);
        $this->assertSame(1, DB::table('tbl_fix_metal')->where('memo', 'SNX close')->count());

        // a post without the field (a page opened before this change) saves as before
        $this->post('/fixmetal?branch='.$this->branch, $this->fixing('SNX legacy'))->assertRedirect('/viewfixings');
        $this->assertSame(1, DB::table('tbl_fix_metal')->where('memo', 'SNX legacy')->count());
    }

    public function test_classic_fixmetal_save_and_new_opens_the_form_again(): void
    {
        $response = $this->post('/fixmetal?branch='.$this->branch, $this->fixing('SNX new', [SaveAndNew::FIELD => SaveAndNew::NEW]));

        $id = (int) DB::table('tbl_fix_metal')->where('memo', 'SNX new')->value('id');
        $this->assertGreaterThan(0, $id);
        $response->assertRedirect('/fixmetal?branch='.$this->branch)
            ->assertSessionHas(SaveAndNew::NOTICE, ['text' => 'Fixing #'.$id.' saved', 'url' => url('/viewfixing?id='.$id), 'link' => 'View / Print']);

        $this->get('/fixmetal?branch='.$this->branch)->assertOk()->assertSee('Fixing #'.$id.' saved')->assertSee(url('/viewfixing?id='.$id), false);
    }

    public function test_classic_fixmetal_refused_in_a_closed_period_keeps_the_input(): void
    {
        $this->closePeriod();

        $this->from('/fixmetal?branch='.$this->branch)
            ->post('/fixmetal?branch='.$this->branch, $this->fixing('SNX closed', [SaveAndNew::FIELD => SaveAndNew::NEW, 'date' => '15/06/2025']))
            ->assertRedirect('/fixmetal?branch='.$this->branch)
            ->assertSessionHas('swal.title', ClosedPeriodException::TITLE)
            ->assertSessionHasInput('memo', 'SNX closed')
            ->assertSessionMissing(SaveAndNew::NOTICE);
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('memo', 'SNX closed')->count());
    }

    // ---- Classic /exchangemetal -----------------------------------------------------------------

    /** A From line of loose gold and a To line (loose gold, or a barcodeable item with one piece). */
    private function exchange(string $memo, bool $barcodes, array $extra = []): array
    {
        $to = $barcodes ? $this->barcodeItem : $this->nonBarcodeItem;
        $post = $extra + [
            'saveexchangemetal' => 'saveexchangemetal', 'exchangemetalbranch' => $this->branch, 'date' => date('d/m/Y'), 'memo' => $memo,
            'item_id' => [$this->nonBarcodeItem, $to], 'productdetailsid' => [0, 0], 'productdesc' => ['SNX loose gold', 'SNX to'],
            'productpurity' => [0.916, 0.916], 'productqty' => [1, 1], 'productgweight' => [5, 5], 'productpweight' => [4.58, 4.58],
            'productunitmaking' => [0, 0], 'producttotalmaking' => [0, 0], 'productbarcodeable' => [2, $barcodes ? 1 : 2], 'exchangetype' => [1, 2],
        ];
        if ($barcodes) {
            $post += ['dproductid' => [$this->barcodeItem], 'countrowtypes' => [1], 'dgweight' => [5], 'dgweighttag' => [5], 'dremarks' => [''], 'dlocation' => [0]];
        }

        return $post;
    }

    public function test_classic_exchangemetal_shows_both_buttons_in_the_footer_and_the_modal(): void
    {
        $this->get('/exchangemetal?branch='.$this->branch)->assertOk()
            ->assertSee('id="nextopenentersubdetails" name="nextopenentersubdetails"', false)
            ->assertSee('id="nextopenentersubdetails_new"', false)
            ->assertSee('id="saveexchangemetal" name="saveexchangemetal"', false)
            ->assertSee('id="saveexchangemetal_new" name="saveexchangemetal"', false);
    }

    public function test_classic_exchangemetal_save_and_close_goes_where_it_went(): void
    {
        $this->post('/exchangemetal?branch='.$this->branch, $this->exchange('SNX close', false, [SaveAndNew::FIELD => SaveAndNew::CLOSE]))
            ->assertRedirect('/viewexchangesem')->assertSessionMissing(SaveAndNew::NOTICE);
        $this->assertSame(1, DB::table('tbl_exchange_metal')->where('memo', 'SNX close')->count());

        $this->post('/exchangemetal?branch='.$this->branch, $this->exchange('SNX tags', true, [SaveAndNew::FIELD => SaveAndNew::CLOSE]));
        $id = (int) DB::table('tbl_exchange_metal')->where('memo', 'SNX tags')->value('id');
        $this->assertSame(1, DB::table('tbl_item_barcode')->where('in_type', 3)->where('in_ref_id', $id)->count());
    }

    public function test_classic_exchangemetal_save_and_close_with_barcodes_goes_to_the_tags(): void
    {
        $response = $this->post('/exchangemetal?branch='.$this->branch, $this->exchange('SNX tags', true));
        $id = (int) DB::table('tbl_exchange_metal')->where('memo', 'SNX tags')->value('id');
        $response->assertRedirect('/barcodeitemsshow?type=3&id='.$id);
    }

    public function test_classic_exchangemetal_save_and_new_opens_the_form_again(): void
    {
        $response = $this->post('/exchangemetal?branch='.$this->branch, $this->exchange('SNX new', false, [SaveAndNew::FIELD => SaveAndNew::NEW]));
        $id = (int) DB::table('tbl_exchange_metal')->where('memo', 'SNX new')->value('id');
        $this->assertGreaterThan(0, $id);
        $response->assertRedirect('/exchangemetal?branch='.$this->branch)
            ->assertSessionHas(SaveAndNew::NOTICE, ['text' => 'Exchange #'.$id.' saved', 'url' => url('/viewexchangemetal?id='.$id), 'link' => 'View / Print']);

        // created barcodes: the notice links to the tag print page the legacy Save went to
        $response = $this->post('/exchangemetal?branch='.$this->branch, $this->exchange('SNX new tags', true, [SaveAndNew::FIELD => SaveAndNew::NEW]));
        $id = (int) DB::table('tbl_exchange_metal')->where('memo', 'SNX new tags')->value('id');
        $response->assertRedirect('/exchangemetal?branch='.$this->branch)
            ->assertSessionHas(SaveAndNew::NOTICE, ['text' => 'Exchange #'.$id.' saved', 'url' => url('/barcodeitemsshow?type=3&id='.$id), 'link' => 'Print tags']);
        $this->assertSame(1, DB::table('tbl_item_barcode')->where('in_type', 3)->where('in_ref_id', $id)->count());
    }

    public function test_classic_exchangemetal_refused_in_a_closed_period(): void
    {
        $this->closePeriod();

        $this->from('/exchangemetal?branch='.$this->branch)
            ->post('/exchangemetal?branch='.$this->branch, $this->exchange('SNX closed', false, [SaveAndNew::FIELD => SaveAndNew::NEW, 'date' => '15/06/2025']))
            ->assertRedirect('/exchangemetal?branch='.$this->branch)
            ->assertSessionHas('swal.title', ClosedPeriodException::TITLE)
            ->assertSessionMissing(SaveAndNew::NOTICE);
        $this->assertSame(0, DB::table('tbl_exchange_metal')->where('memo', 'SNX closed')->count());
    }

    // ---- Filament Fix Metal ---------------------------------------------------------------------

    private function fixForm(string $memo): array
    {
        return ['branch' => $this->branch, 'type' => 0, 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1,
            'metalozrate' => 2000, 'pweight' => 10, 'amount' => 2362, 'memo' => $memo, 'date' => date('Y-m-d')];
    }

    public function test_filament_fix_metal_save_and_new_leaves_a_fresh_form(): void
    {
        $page = Livewire::withQueryParams(['branch' => $this->branch])->test(CreateFixMetal::class)
            ->assertSee('Save & New')->assertSee('Save & Close')
            ->fillForm($this->fixForm('SNX panel new'))
            ->call('createAnother')
            ->assertHasNoFormErrors()
            ->assertNoRedirect();

        $id = (int) DB::table('tbl_fix_metal')->where('memo', 'SNX panel new')->value('id');
        $this->assertGreaterThan(0, $id);
        $page->assertNotified('Fixing #'.$id.' saved')
            ->assertSet('data.branch', $this->branch)
            ->assertSet('data.memo', null)
            ->assertSet('data.party', null)
            ->assertSet('data.pweight', null)
            ->assertSet('data.id', TransactionMath::nextId('tbl_fix_metal'))
            ->assertSet('data.metalozrate', TransactionMath::defaultOzRate()); // the live rate again, as on a fresh page
        $this->assertStringStartsWith(date('Y-m-d'), (string) $page->get('data.date'));

        // the fresh form saves the next fixing
        $page->fillForm(['party' => $this->party, 'currency' => 1, 'metalozrate' => 2100, 'pweight' => 2, 'amount' => 470, 'memo' => 'SNX panel second'])
            ->call('createAnother')->assertHasNoFormErrors();
        $this->assertSame($this->branch, (int) DB::table('tbl_fix_metal')->where('memo', 'SNX panel second')->value('branch'));
    }

    public function test_filament_fix_metal_save_and_close_goes_to_the_list(): void
    {
        Livewire::withQueryParams(['branch' => $this->branch])->test(CreateFixMetal::class)
            ->fillForm($this->fixForm('SNX panel close'))
            ->call('saveAndClose')
            ->assertHasNoFormErrors()
            ->assertRedirect(FixMetalResource::getUrl('index'));
        $this->assertSame(1, DB::table('tbl_fix_metal')->where('memo', 'SNX panel close')->count());
    }

    public function test_filament_fix_metal_refused_in_a_closed_period_keeps_the_form(): void
    {
        $this->closePeriod();

        Livewire::withQueryParams(['branch' => $this->branch])->test(CreateFixMetal::class)
            ->fillForm(['date' => '2025-06-15'] + $this->fixForm('SNX panel closed'))
            ->call('createAnother')
            ->assertNotified(ClosedPeriodException::TITLE)
            ->assertSet('data.memo', 'SNX panel closed')
            ->assertSet('data.party', $this->party);
        $this->assertSame(0, DB::table('tbl_fix_metal')->where('memo', 'SNX panel closed')->count());
    }

    // ---- Filament Exchange Metal ----------------------------------------------------------------

    private function line(int $item, int $barcodeable, int $type, array $extra = []): array
    {
        return $extra + [
            'item' => ($barcodeable === 2 ? '00' : '0').$item, 'item_id' => $item, 'barcodeable' => $barcodeable, 'item_details_id' => 0,
            'description' => 'SNX line', 'purity' => 0.916, 'quantity' => 1, 'gweight' => 5, 'pweight' => 4.58,
            'unitmaking' => 0, 'totalmaking' => 0, 'type' => $type, 'pieces' => [],
        ];
    }

    private function exchangeForm(string $memo, bool $barcodes): array
    {
        $to = $barcodes
            ? $this->line($this->barcodeItem, 1, ExchangeMath::TYPE_IN)
            : $this->line($this->nonBarcodeItem, 2, ExchangeMath::TYPE_IN);

        return ['branch' => $this->branch, 'date' => date('Y-m-d'), 'memo' => $memo,
            'lines' => [$this->line($this->nonBarcodeItem, 2, ExchangeMath::TYPE_OUT), $to]];
    }

    /** fillForm() leaves the nested pieces repeater empty: the To line's one piece is set after it. */
    private function fillExchange($page, string $memo, bool $barcodes)
    {
        $page->fillForm($this->exchangeForm($memo, $barcodes));
        if ($barcodes) {
            $page->set('data.lines.1.pieces', [['id' => null, 'barcode' => null, 'readonly' => null, 'gweight' => 5, 'gweighttag' => 5, 'remarks' => '', 'location' => null]]);
        }

        return $page;
    }

    public function test_filament_exchange_save_and_new_leaves_a_fresh_form(): void
    {
        $undo = Repeater::fake();

        try {
            $page = $this->fillExchange(Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExchangeMetal::class), 'SNX panel new', false)
                ->call('createAnother')
                ->assertHasNoFormErrors()
                ->assertNoRedirect();

            $id = (int) DB::table('tbl_exchange_metal')->where('memo', 'SNX panel new')->value('id');
            $this->assertGreaterThan(0, $id);
            $this->assertSame(2, DB::table('tbl_exchange_metal_details')->where('exchange_metal_id', $id)->count());
            $page->assertNotified('Exchange #'.$id.' saved')
                ->assertSet('data.branch', $this->branch)
                ->assertSet('data.memo', null)
                ->assertSet('data.lines', []);
            $this->assertStringStartsWith(date('Y-m-d'), (string) $page->get('data.date'));

            // with barcodes: still a fresh form, the notice links to the tags
            $this->fillExchange($page, 'SNX panel new tags', true)
                ->call('createAnother')
                ->assertHasNoFormErrors()
                ->assertNoRedirect()
                ->assertSet('data.lines', []);
            $id = (int) DB::table('tbl_exchange_metal')->where('memo', 'SNX panel new tags')->value('id');
            $this->assertSame(1, DB::table('tbl_item_barcode')->where('in_type', 3)->where('in_ref_id', $id)->count());
            $sent = new Notifications;
            $sent->mount();
            $tags = $sent->notifications->first(fn (Notification $n): bool => $n->getTitle() === 'Exchange #'.$id.' saved');
            $this->assertNotNull($tags, 'the Save & New notification was sent');
            $action = $tags->toArray()['actions'][0] ?? [];
            $this->assertSame('Print tags', $action['label'] ?? null);
            $this->assertSame(PrintBatch::getUrl(['type' => ExchangeMath::EXCHANGE_IN_TYPE, 'id' => $id]), $action['url'] ?? null);
        } finally {
            $undo();
        }
    }

    public function test_filament_exchange_save_and_new_goes_on_after_the_closing_password(): void
    {
        ClosingDate::instance()->saveSettings('31/12', 'snx-secret');
        $undo = Repeater::fake();

        try {
            $page = $this->fillExchange(Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExchangeMetal::class), 'SNX panel locked', false)
                ->fillForm(['date' => '2025-06-15'])
                ->call('createAnother')
                ->assertActionMounted('closingPassword');
            $this->assertSame(0, DB::table('tbl_exchange_metal')->where('memo', 'SNX panel locked')->count());

            $page->fillForm(['closing_password' => 'snx-secret'])->callMountedAction()
                ->assertNoRedirect()
                ->assertSet('data.memo', null)
                ->assertSet('data.lines', []);
            $this->assertSame(1, DB::table('tbl_exchange_metal')->where('memo', 'SNX panel locked')->count());
        } finally {
            $undo();
        }
    }

    public function test_filament_exchange_save_and_close_goes_where_it_went(): void
    {
        $undo = Repeater::fake();

        try {
            $this->fillExchange(Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExchangeMetal::class), 'SNX panel close', false)
                ->call('saveAndClose')
                ->assertHasNoFormErrors()
                ->assertRedirect(ExchangeMetalResource::getUrl('index'));

            $page = $this->fillExchange(Livewire::withQueryParams(['branch' => $this->branch])->test(CreateExchangeMetal::class), 'SNX panel close tags', true)
                ->call('saveAndClose')
                ->assertHasNoFormErrors();
            $id = (int) DB::table('tbl_exchange_metal')->where('memo', 'SNX panel close tags')->value('id');
            $page->assertRedirect(PrintBatch::getUrl(['type' => ExchangeMath::EXCHANGE_IN_TYPE, 'id' => $id]));
        } finally {
            $undo();
        }
    }
}
