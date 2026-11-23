<?php

namespace Tests\Feature;

use App\Filament\Resources\Openings\OpeningResource;
use App\Filament\Resources\Openings\Pages\EditOpening;
use App\Models\Party;
use App\Models\User;
use App\Services\SiteConfig;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The panel's Edit Opening of an ordinary (unlocked) metal opening with barcode pieces, the same as the
 * classic edit (EditopeningController): pieces in stock keep their barcode number, only new pieces get
 * new barcodes and the Print Barcodes page, and a piece sold while the form was open is left as it is
 * and cannot be removed. (An opening that already has a sold piece is not opened for editing, in the
 * classic list and in the panel alike.)
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PanelOpeningEditTest.php
 */
class PanelOpeningEditTest extends TestCase
{
    use InsertsLegacyRows;

    private int $opening;

    private int $line;

    /** @var list<int> barcode row ids, in order */
    private array $pieces = [];

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        // a closing date set while trying the app out locally must not close this test's dates (rolled back)
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => null]);
        DB::table('tbl_branch')->update(['closing_date' => null]);
        app(SiteConfig::class)->refresh();
        config(['legacy.branch_limit' => 100]);

        $branch = $this->row('tbl_branch', ['name' => 'Panel Opening Edit Branch']);
        Party::ensureShareholders();
        $shareholder = (int) Party::defaultShareholder($branch);
        $item = $this->row('tbl_item', ['item_code' => 'POE-'.$branch, 'description' => 'Ring 22K', 'barcodeable' => 1, 'actual_purity' => 0.916, 'standard_purity' => 0.916, 'karat' => '22']);

        $this->opening = $this->row('tbl_opening', ['date' => date('Y-m-d'), 'totalquantity' => 3, 'totalgweight' => 30, 'totalpweight' => 27.48,
            'subtotalmaking' => 150, 'totalmaking' => 150, 'branch' => $branch, 'from_party' => $shareholder, 'locked' => 0]);
        $this->line = $this->row('tbl_opening_details', ['opening_id' => $this->opening, 'item_id' => $item, 'description' => 'Ring 22K', 'purity' => 0.916,
            'quantity' => 3, 'gweight' => 30, 'pweight' => 27.48, 'unitmaking' => 5, 'totalmaking' => 150, 'branch' => $branch]);
        for ($i = 0; $i < 3; $i++) {
            $id = $this->row('tbl_item_barcode', ['in_type' => 4, 'in_ref_id' => $this->opening, 'in_ref_details_id' => $this->line, 'item_id' => $item,
                'description' => 'Ring 22K', 'purity' => 0.916, 'gweight' => 10, 'gweighttag' => 10, 'pweight' => 9.16, 'unitmaking' => 5, 'branch' => $branch, 'remarks' => '']);
            DB::table('tbl_item_barcode')->where('id', $id)->update(['barcode' => 'POE'.$id]);
            $this->pieces[] = $id;
        }

        $this->actingAs(User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    /** barcode => [gweight, line id, sold] of the opening's pieces */
    private function pieces(): array
    {
        return DB::table('tbl_item_barcode')->where('in_type', 4)->where('in_ref_id', $this->opening)->orderBy('id')->get()
            ->mapWithKeys(fn ($p) => [$p->barcode => [(float) $p->gweight, (int) $p->in_ref_details_id, (int) $p->available]])->all();
    }

    private function barcodes(): array
    {
        return array_map(fn ($id) => 'POE'.$id, $this->pieces);
    }

    public function test_an_edit_keeps_every_barcode_number(): void
    {
        $page = Livewire::test(EditOpening::class, ['record' => $this->opening]);
        $line = array_key_first($page->get('data.lines'));
        $first = array_key_first($page->get("data.lines.$line.pieces"));

        $page->set("data.lines.$line.description", 'Ring 22K edited')
            ->set("data.lines.$line.pieces.$first.gweight", 12)
            ->set("data.lines.$line.gweight", 32)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(OpeningResource::getUrl('index'));   // no new piece: back to the list, not Print Barcodes

        $newLine = (int) DB::table('tbl_opening_details')->where('opening_id', $this->opening)->value('id');
        $this->assertSame(array_combine($this->barcodes(), [[12.0, $newLine, 0], [10.0, $newLine, 0], [10.0, $newLine, 0]]), $this->pieces(), 'same numbers, the edit applied');
        $this->assertSame($this->pieces, DB::table('tbl_item_barcode')->where('in_ref_id', $this->opening)->where('in_type', 4)->orderBy('id')->pluck('id')->all(), 'same rows');
        $this->assertSame('Ring 22K edited', DB::table('tbl_item_barcode')->where('id', $this->pieces[0])->value('description'));
        $this->assertSame(1, DB::table('tbl_opening_audit')->where('opening_id', $this->opening)->where('action', 'Edited')->count());

        // saved again unchanged: still the same barcodes
        Livewire::test(EditOpening::class, ['record' => $this->opening])->call('save')->assertHasNoErrors();
        $this->assertSame($this->barcodes(), array_keys($this->pieces()));
    }

    public function test_a_new_piece_gets_a_new_barcode_and_the_print_page(): void
    {
        $page = Livewire::test(EditOpening::class, ['record' => $this->opening]);
        $line = array_key_first($page->get('data.lines'));
        $pieces = $page->get("data.lines.$line.pieces");
        $pieces['new-piece'] = ['id' => null, 'barcode' => null, 'readonly' => null, 'gweight' => 5, 'gweighttag' => 5, 'remarks' => '', 'location' => null];

        $page->set("data.lines.$line.quantity", 4)
            ->set("data.lines.$line.gweight", 35)
            ->set("data.lines.$line.pieces", $pieces)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertStringContainsString('print-batch', (string) ($page->effects['redirect'] ?? ''), 'a new piece opens Print Barcodes');
        $barcodes = array_keys($this->pieces());
        $this->assertCount(4, $barcodes);
        $this->assertSame($this->barcodes(), array_slice($barcodes, 0, 3));
        $this->assertStringStartsNotWith('POE', $barcodes[3], 'the new piece has a new barcode');
    }

    /** A piece sold after the form was opened is kept as it is, and cannot be dropped from the form. */
    public function test_a_piece_sold_meanwhile_is_kept_and_cannot_be_removed(): void
    {
        $page = Livewire::test(EditOpening::class, ['record' => $this->opening]);
        $line = array_key_first($page->get('data.lines'));
        $keys = array_keys($page->get("data.lines.$line.pieces"));
        DB::table('tbl_item_barcode')->where('id', $this->pieces[2])->update(['available' => 1]);   // sold meanwhile

        // its weight typed over in the form is not applied; the sale stays
        $page->set("data.lines.$line.pieces.{$keys[2]}.gweight", 99)->call('save')->assertHasNoErrors();
        $this->assertSame([10.0, 1], [array_values($this->pieces())[2][0], array_values($this->pieces())[2][2]]);
        $this->assertSame($this->barcodes(), array_keys($this->pieces()));

        // removed from the form: refused, nothing changes
        $page = Livewire::test(EditOpening::class, ['record' => $this->opening]);   // (the list would no longer offer Edit; the page is still reachable)
        if ($page->get('data.lines') === null) {
            $this->assertTrue(true, 'the panel no longer opens an opening with a sold piece');

            return;
        }
        $line = array_key_first($page->get('data.lines'));
        $pieces = $page->get("data.lines.$line.pieces");
        array_pop($pieces);
        $page->set("data.lines.$line.quantity", 2)->set("data.lines.$line.gweight", 20)->set("data.lines.$line.pieces", $pieces)
            ->call('save')->assertHasErrors(['data.lines']);
        $this->assertCount(3, $this->pieces());
    }

    public function test_a_forged_id_of_another_documents_barcode_is_a_new_piece(): void
    {
        $item = (int) DB::table('tbl_item')->where('item_code', 'like', 'POE-%')->value('id');
        $other = $this->row('tbl_item_barcode', ['in_type' => 1, 'in_ref_id' => 999999, 'in_ref_details_id' => 1, 'item_id' => $item,
            'description' => 'Another bill', 'purity' => 0.916, 'gweight' => 7, 'gweighttag' => 7, 'pweight' => 6.41, 'unitmaking' => 5, 'branch' => 1, 'remarks' => '']);
        $before = (array) DB::table('tbl_item_barcode')->where('id', $other)->first();

        $page = Livewire::test(EditOpening::class, ['record' => $this->opening]);
        $line = array_key_first($page->get('data.lines'));
        $pieces = $page->get("data.lines.$line.pieces");
        $pieces['forged'] = ['id' => $other, 'barcode' => 'X', 'readonly' => 1, 'gweight' => 1, 'gweighttag' => 1, 'remarks' => '', 'location' => null];

        $page->set("data.lines.$line.quantity", 4)->set("data.lines.$line.gweight", 31)->set("data.lines.$line.pieces", $pieces)->call('save')->assertHasNoErrors();

        $this->assertSame($before, (array) DB::table('tbl_item_barcode')->where('id', $other)->first(), 'another document\'s barcode is untouched');
        $this->assertCount(4, $this->pieces());
    }
}
