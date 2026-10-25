<?php

namespace Tests\Feature\GoldLedger;

use App\Models\User;
use App\Support\GoldLedger\EventKind;
use App\Support\GoldLedger\Ledger;
use App\Support\GoldLedger\SourceType;
use Illuminate\Support\Facades\DB;

/**
 * The Classic (AdminLTE) writers post to the gold ledger through GoldLedger::sync(), and a live
 * ledger's refusal rolls the whole document back and comes back as a SweetAlert (forms) or a
 * JSON 422 (ajax writers) — bootstrap/app.php.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/GoldLedger/ClassicHooksTest.php
 */
class ClassicHooksTest extends GoldLedgerTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::where('role', 1)->firstOrFail();
    }

    /** The fields fixmetal.blade.php posts (type 0 = Buy, 1 = Sell). */
    private function fixingForm(int $type, float $pweight, float $amount, string $ref): array
    {
        return [
            'savefixmetal' => '1', 'fixingrefnumber' => $ref, 'typefixmetal' => $type,
            'metalozrate' => 1, 'metalgrate' => 0, 'metalexchangerate' => 1, 'date' => date('d/m/Y'),
            'party' => $this->party, 'currency' => 1, 'exchangeratefixmetal' => 1, 'memo' => '',
            'pweight' => $pweight, 'amount' => $amount, 'fixmetalbranch' => $this->branch,
        ];
    }

    private function fixingId(string $ref): ?int
    {
        $id = DB::table('tbl_fix_metal')->where('fixingrefnumber', $ref)->value('id');

        return $id === null ? null : (int) $id;
    }

    public function test_the_classic_fixing_pages_post_buy_and_sell_fixings(): void
    {
        $buyRef = 'LEDGER-BUY-'.uniqid();
        $this->actingAs($this->admin)->post('/fixmetal', $this->fixingForm(0, 10, 1000, $buyRef))->assertRedirect('/viewfixings');
        $buy = $this->fixingId($buyRef);
        $this->assertNotNull($buy);

        $layer = DB::table('tbl_ledger_layer')->where('source_type', SourceType::FIXING)->where('source_id', $buy)
            ->where('pool_kind', Ledger::POOL_PRICED)->where('status', Ledger::ACTIVE)->first();
        $this->assertNotNull($layer, 'a buy fixing brings priced gold in');
        $this->assertSame('10.000', number_format((float) $layer->qty, 3, '.', ''));
        $this->assertMoney(1000, $layer->cost);

        $sellRef = 'LEDGER-SELL-'.uniqid();
        $this->actingAs($this->admin)->post('/fixmetal', $this->fixingForm(1, 4, 480, $sellRef))->assertRedirect('/viewfixings');
        $sell = $this->fixingId($sellRef);

        $event = $this->events(EventKind::SELL_FIXING, SourceType::FIXING, $sell)[0] ?? null;
        $this->assertNotNull($event, 'a sell fixing takes priced gold out FIFO');
        $this->assertMoney(480, $event->revenue);
        $this->assertMoney(400, $event->cost);
        $this->assertMoney(80, $event->realized);

        // the edit page reposts it: 4 g → 5 g at the same 120 / g
        $this->actingAs($this->admin)
            ->post('/editfixing?id='.$sell, ['saveeditfixmetal' => '1'] + $this->fixingForm(1, 5, 600, $sellRef))
            ->assertRedirect('/viewfixings');
        $event = $this->events(EventKind::SELL_FIXING, SourceType::FIXING, $sell)[0];
        $this->assertMoney(600, $event->revenue);
        $this->assertMoney(500, $event->cost);

        // and the list's delete (ajaxdelete type 19) reverses it
        $this->actingAs($this->admin)->post('/ajax/ajaxdelete', ['id' => $sell, 'type' => 19])->assertOk();
        $this->assertSame([], $this->events(EventKind::SELL_FIXING, SourceType::FIXING, $sell));
    }

    public function test_the_classic_deletes_of_an_opening_and_a_party_reverse_their_posting(): void
    {
        $chain = $this->item();
        $this->sync(SourceType::OPENING, $opening = $this->opening('2026-01-01', [[$chain, 100, 91.6, 300]], 100));
        $active = fn (string $table, string $type, int $id) => DB::table($table)->where('source_type', $type)->where('source_id', $id)->where('status', Ledger::ACTIVE)->count();
        $this->assertGreaterThan(0, $active('tbl_ledger_layer', SourceType::OPENING, $opening));

        $this->actingAs($this->admin)->post('/ajax/ajaxdelete', ['id' => $opening, 'type' => 14])->assertOk();
        $this->assertSame(0, $active('tbl_ledger_layer', SourceType::OPENING, $opening));

        DB::table('tbl_party')->where('id', $this->party)->update(['metal_opening_balance' => 25, 'metal_opening_creditdebit' => 1]);
        $this->sync(SourceType::PARTY_OPENING, $this->party);
        $this->assertSame(1, $active('tbl_ledger_obligation', SourceType::PARTY_OPENING, $this->party));

        $this->actingAs($this->admin)->post('/ajax/ajaxdelete', ['id' => $this->party, 'type' => 5])->assertOk();
        $this->assertSame(0, $active('tbl_ledger_obligation', SourceType::PARTY_OPENING, $this->party));
    }

    public function test_a_live_ledger_refuses_a_classic_form_and_nothing_is_saved(): void
    {
        $this->goLive();
        $ref = 'LEDGER-REFUSED-'.uniqid();

        // a sell fixing with no priced gold on hand
        $this->actingAs($this->admin)
            ->from('/fixmetal?branch='.$this->branch)
            ->post('/fixmetal', $this->fixingForm(1, 5, 600, $ref))
            ->assertRedirect('/fixmetal?branch='.$this->branch)
            ->assertSessionHas('swal', fn (array $swal) => $swal['title'] === 'Not enough priced gold'
                && str_contains($swal['text'], 'Fix (price) the metal first')
                && $swal['icon'] === 'error');

        $this->assertNull($this->fixingId($ref), 'the refused fixing was rolled back');
        $this->assertSame([], $this->events(EventKind::SELL_FIXING));
    }

    public function test_a_live_ledger_refuses_an_ajax_delete_with_a_json_422_and_keeps_the_document(): void
    {
        $this->sync(SourceType::FIXING, $buy = $this->fixing(date('Y-m-d'), 0, 10, 1000));
        $this->sync(SourceType::FIXING, $this->fixing(date('Y-m-d'), 1, 5, 600));
        $this->goLive();

        // deleting the buy would take back priced gold the sell fixing already took out
        $this->actingAs($this->admin)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/ajax/ajaxdelete', ['id' => $buy, 'type' => 19])
            ->assertStatus(422)
            ->assertJson(['ledger' => true, 'title' => 'Priced gold already used']);

        $this->assertTrue(DB::table('tbl_fix_metal')->where('id', $buy)->exists(), 'the refused delete was rolled back');
        $this->assertSame(1, DB::table('tbl_ledger_layer')->where('source_type', SourceType::FIXING)->where('source_id', $buy)->where('status', Ledger::ACTIVE)->count());
    }
}
