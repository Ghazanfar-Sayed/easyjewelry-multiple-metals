<?php

namespace Tests\Feature;

use App\Filament\Resources\FixMetals\Pages\EditFixMetal;
use App\Filament\Resources\FixMetals\Pages\ListFixMetals;
use App\Filament\Resources\FixMetals\Pages\ViewFixMetal;
use App\Models\FixMetal;
use App\Models\User;
use App\Services\Deletion\LegacyDeleter;
use App\Support\BalanceCache;
use App\Support\DocumentFixing;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Facades\Filament;
use Filament\Support\Exceptions\Halt;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * A fixing raised by a bill / invoice / opening (tbl_fix_metal.bill_id / invoice_id / opening_id) is
 * neither edited nor deleted on its own (DocumentFixing::owner()): Edit and Delete are off on the
 * fixings lists (Classic /viewfixings, /admin/fix-metals), the edit pages send it back to its view
 * page, and the server refuses the delete (ajaxdelete 19, LegacyDeleter) and the save. A stand-alone
 * fixing, and a leftover whose document is gone, are unchanged.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/DocumentFixingLockTest.php
 */
class DocumentFixingLockTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private int $branch;

    private int $party;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        LegacyAccess::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->branch = (int) DB::table('tbl_branch')->min('id');
        $this->party = $this->row('tbl_party', ['party_name' => 'Lock Party', 'contact_number' => '971-4-'.random_int(1000000, 9999999), 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();

        parent::tearDown();
    }

    private function fixing(array $link = []): int
    {
        return $this->row('tbl_fix_metal', $link + [
            'type' => 1, 'party' => $this->party, 'currency' => 1, 'exchangerate' => 1, 'branch' => $this->branch,
            'pweight' => 100, 'amount' => 38000, 'memo' => 'Lock test', 'metal_type_id' => Metal::GOLD,
            'date' => date('Y-m-d'), 'creator' => (int) $this->admin->userid,
        ]);
    }

    private function billFixing(): array
    {
        $bill = $this->row('tbl_bill', ['party' => $this->party, 'branch' => $this->branch, 'date' => date('Y-m-d')]);

        return [$bill, $this->fixing(['bill_id' => $bill, 'memo' => 'Bill #'.$bill])];
    }

    public function test_owner_names_the_existing_document_only(): void
    {
        [$bill, $fixing] = $this->billFixing();
        $invoice = $this->row('tbl_invoice', ['party' => $this->party, 'branch' => $this->branch, 'date' => date('Y-m-d')]);
        $opening = $this->row('tbl_opening', ['branch' => $this->branch]);

        $this->assertSame('Bill #'.$bill, DocumentFixing::ownerOf($fixing));
        $this->assertSame('Invoice #'.$invoice, DocumentFixing::ownerOf($this->fixing(['invoice_id' => $invoice])));
        $this->assertSame('Opening #'.$opening, DocumentFixing::ownerOf($this->fixing(['opening_id' => $opening])));
        $this->assertNull(DocumentFixing::ownerOf($this->fixing()));
        // a leftover of a deleted bill can be cleaned up
        $this->assertNull(DocumentFixing::ownerOf($this->fixing(['bill_id' => (int) DB::table('tbl_bill')->max('id') + 1000])));

        $this->assertSame('This fixing belongs to Bill #'.$bill.'. It changes with the bill: Unfix, edit or delete the bill instead.', DocumentFixing::lockMessage('Bill #'.$bill));
    }

    public function test_classic_delete_of_a_document_fixing_is_refused(): void
    {
        [$bill, $fixing] = $this->billFixing();

        $this->actingAs($this->admin)->post('/ajax/ajaxdelete', ['id' => $fixing, 'type' => 19])
            ->assertStatus(422)->assertJson(['title' => 'Not deleted !', 'message' => DocumentFixing::lockMessage('Bill #'.$bill)]);
        $this->assertTrue(DB::table('tbl_fix_metal')->where('id', $fixing)->exists());

        $free = $this->fixing();
        $this->actingAs($this->admin)->post('/ajax/ajaxdelete', ['id' => $free, 'type' => 19])->assertOk();
        $this->assertFalse(DB::table('tbl_fix_metal')->where('id', $free)->exists());
    }

    public function test_classic_list_and_edit_page(): void
    {
        [$bill, $fixing] = $this->billFixing();
        $free = $this->fixing();
        $message = e(DocumentFixing::lockMessage('Bill #'.$bill));

        $html = $this->actingAs($this->admin)->get('/viewfixings')->assertOk()->getContent();
        $this->assertStringContainsString('title="'.$message.'"', $html);
        $this->assertStringNotContainsString('/editfixing?id='.$fixing.'"', $html);
        $this->assertStringContainsString('/editfixing?id='.$free.'"', $html);

        $this->actingAs($this->admin)->get('/editfixing?id='.$fixing)->assertRedirect('/viewfixing?id='.$fixing);
        $this->actingAs($this->admin)->get('/viewfixing?id='.$fixing)->assertOk()->assertSee($message, false);
        $this->actingAs($this->admin)->get('/editfixing?id='.$free)->assertOk();

        $this->actingAs($this->admin)->post('/editfixing?id='.$fixing, ['saveeditfixmetal' => 1, 'pweight' => 1, 'amount' => 1])->assertForbidden();
        $this->assertSame(100.0, (float) DB::table('tbl_fix_metal')->where('id', $fixing)->value('pweight'));
    }

    public function test_server_delete_is_refused(): void
    {
        [, $fixing] = $this->billFixing();

        try {
            app(LegacyDeleter::class)->delete(LegacyDeleter::FIX_METAL, $fixing, (int) $this->admin->userid);
            $this->fail('The fixing of a bill was deleted.');
        } catch (Halt) {
        }
        $this->assertTrue(DB::table('tbl_fix_metal')->where('id', $fixing)->exists());
    }

    public function test_filament_list_view_and_edit(): void
    {
        [, $fixing] = $this->billFixing();
        $free = $this->fixing();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs($this->admin)->test(ListFixMetals::class)
            ->assertTableActionDisabled('edit', FixMetal::find($fixing))
            ->assertTableActionDisabled('delete', FixMetal::find($fixing))
            ->assertTableActionEnabled('edit', FixMetal::find($free))
            ->assertTableActionEnabled('delete', FixMetal::find($free));

        Livewire::actingAs($this->admin)->test(ViewFixMetal::class, ['record' => $fixing])->assertActionDisabled('edit');
        Livewire::actingAs($this->admin)->test(ViewFixMetal::class, ['record' => $free])->assertActionEnabled('edit');

        Livewire::actingAs($this->admin)->test(EditFixMetal::class, ['record' => $fixing])->assertRedirect();
        Livewire::actingAs($this->admin)->test(EditFixMetal::class, ['record' => $free])->assertNoRedirect();
    }
}
