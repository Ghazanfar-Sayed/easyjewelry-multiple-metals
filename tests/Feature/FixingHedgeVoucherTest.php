<?php

namespace Tests\Feature;

use App\Filament\Resources\FixMetals\Pages\ViewFixMetal;
use App\Models\Role;
use App\Models\User;
use App\Services\SiteConfig;
use App\Support\BalanceCache;
use App\Support\HedgeFixingVoucher;
use App\Support\HedgeVoucherMessage;
use App\Support\LegacyAccess;
use App\Support\Metal;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * The Sales / Purchase Fixing Hedge Voucher (App\Support\HedgeFixingVoucher), Classic
 * /fixinghedgevoucher and /admin/print/hedge-voucher/{source}/{id}: the client's sample SFS0000000052
 * (a Sell fixing of 540,000 g Silver at USD 49.60/oz = AED 3,163,773.08), the Buy mirror, a hedged
 * invoice of two metals as one voucher, the whole-dirham Net Amount, the balance including the voucher,
 * the customer message (default / override / cleared), the permission guard, and that saving the
 * message changes nothing else.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/FixingHedgeVoucherTest.php
 */
class FixingHedgeVoucherTest extends TestCase
{
    use InsertsLegacyRows;

    private const AMOUNT = 3163773.08;

    private const GRAMS = 540000.0;

    private int $branch;

    private int $silver;

    private int $party;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->branch = $this->row('tbl_branch', ['name' => 'HV Branch', 'address' => 'Office No. 57, Gold Souq, Deira, Dubai', 'email' => 'hv@example.com', 'mobile_number' => '971-4-2386838']);
        $this->silver = $this->row('tbl_metal_type', ['name' => 'HV Silver', 'rate' => 5.86]);
        DB::table('tbl_branch_metal_type')->insert([
            ['branch_id' => $this->branch, 'metal_type_id' => Metal::GOLD],
            ['branch_id' => $this->branch, 'metal_type_id' => $this->silver],
        ]);
        Metal::flush();

        $this->party = $this->row('tbl_party', [
            'party_name' => 'SHAHRAZAD JEWELLERY LLC', 'contact_number' => '971-4-'.random_int(1000000, 9999999), 'type' => 2, 'currency' => 1,
            'branch' => $this->branch, 'address' => 'GOLD CENTRE BUILDING, MEZZANINE FLOOR, SHOP NO. M-031, GOLD SOUQ, DEIRA',
            'city' => 'Dubai', 'country' => 'AE', 'trn' => '100326525100003',
        ]);
        $this->setDefaultMessage(null);

        $this->admin = User::where('role', 1)->firstOrFail();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        Metal::flush();
        app(SiteConfig::class)->refresh();
        LegacyAccess::flush();

        parent::tearDown();
    }

    private function setDefaultMessage(?string $message): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['hedge_voucher_message' => $message]);
        app(SiteConfig::class)->refresh();
    }

    /** The client's sample: a stand-alone Sell fixing of 540,000 g silver at USD 49.60/oz. */
    private function fixing(array $values = []): int
    {
        return $this->row('tbl_fix_metal', $values + [
            'fixingrefnumber' => '', 'type' => 1, 'metalozrate' => 49.60, 'metalexchangerate' => 3.674,
            'metalgrate' => self::AMOUNT / self::GRAMS, 'date' => date('Y-m-d'), 'party' => $this->party, 'currency' => 1,
            'exchangerate' => 1, 'memo' => 'HEDGING AGAINST PURCHASE OF SILVER 540,000.000 GRAMS', 'pweight' => self::GRAMS,
            'amount' => self::AMOUNT, 'metal_type_id' => $this->silver, 'branch' => $this->branch, 'creator' => $this->admin->userid,
        ]);
    }

    /** Both UIs render the same sheet. */
    private function prints(string $source, int $id): array
    {
        return [
            $this->actingAs($this->admin)->get('/admin/print/hedge-voucher/'.$source.'/'.$id)->assertOk(),
            $this->actingAs($this->admin)->get('/fixinghedgevoucher?source='.$source.'&id='.$id)->assertOk(),
        ];
    }

    public function test_the_sample_sell_fixing_prints_like_the_clients_voucher_in_both_uis(): void
    {
        $id = $this->fixing();
        $number = 'SFS'.str_pad((string) $id, 10, '0', STR_PAD_LEFT);

        foreach ($this->prints('fixing', $id) as $response) {
            $response->assertSeeText('Sales Fixing Hedge Voucher')
                ->assertSeeText($number)
                ->assertSeeText('SHAHRAZAD JEWELLERY LLC')
                ->assertSeeText('GOLD CENTRE BUILDING, MEZZANINE FLOOR, SHOP NO. M-031, GOLD SOUQ, DEIRA')
                ->assertSeeText('DUBAI')
                ->assertSeeText('UNITED ARAB EMIRATES')
                ->assertSeeText('100326525100003')
                ->assertSeeText(date('d/m/Y'))
                ->assertSeeTextInOrder(['USD 49.60 per OZ', 'AED 5.86 per GMS'])
                ->assertSeeTextInOrder(['HV SILVER', '540,000.000', '5.86', '3,163,773.08'])
                ->assertSeeTextInOrder(['Total', '540,000.000', '3,163,773.08'])
                ->assertSeeTextInOrder(['In Words', 'AED Three million one hundred sixty-three thousand seven hundred seventy-three Only'])
                ->assertSeeTextInOrder(['Net Amount', 'AED', '3,163,773.00'])
                ->assertSeeTextInOrder(['Notes', 'HEDGING AGAINST PURCHASE OF SILVER 540,000.000 GRAMS'])
                // the account entries keep the exact amount
                ->assertSeeTextInOrder(['Debited', 'AED 3,163,773.08', 'Credited', '540,000.000 GMS'])
                // the balance includes this voucher: the party now owes the money (Dr) and is owed the grams (Cr)
                ->assertSeeTextInOrder(['Balance as of', 'Cash (AED)', '3,163,773.08', 'Dr', 'HV SILVER (GMS)', '540,000.000', 'Cr'])
                ->assertSeeTextInOrder(['For', 'Received By', 'Checked By', strtoupper((string) $this->admin->username), 'Prepared By', 'Authorised Signatory'])
                ->assertDontSee('class="hv-message"', false); // no default message, no override: no box
        }
    }

    public function test_a_buy_fixing_is_the_purchase_voucher_with_the_entries_mirrored(): void
    {
        $id = $this->fixing(['type' => 0]);

        foreach ($this->prints('fixing', $id) as $response) {
            $response->assertSeeText('Purchase Fixing Hedge Voucher')
                ->assertSeeText('PFS'.str_pad((string) $id, 10, '0', STR_PAD_LEFT))
                ->assertSeeTextInOrder(['Credited', 'AED 3,163,773.08', 'Debited', '540,000.000 GMS'])
                ->assertSeeTextInOrder(['Balance as of', 'Cash (AED)', '3,163,773.08', 'Cr', 'HV SILVER (GMS)', '540,000.000', 'Dr']);
        }
    }

    public function test_the_net_amount_rounds_to_the_nearest_whole_unit_on_the_print_only(): void
    {
        $this->assertSame(3163773.0, HedgeFixingVoucher::net(3163773.08));
        $this->assertSame(3178444.0, HedgeFixingVoucher::net(3178443.80));
        $this->assertSame(11.0, HedgeFixingVoucher::net(10.50));

        $id = $this->fixing(['amount' => 3178443.80]);
        foreach ($this->prints('fixing', $id) as $response) {
            $response->assertSeeTextInOrder(['Net Amount', 'AED', '3,178,444.00'])
                ->assertSeeTextInOrder(['Debited', 'AED 3,178,443.80'])
                ->assertSeeText('AED Three million one hundred seventy-eight thousand four hundred forty-four Only');
        }
    }

    public function test_the_message_follows_the_default_the_override_or_none(): void
    {
        $id = $this->fixing();

        // the Settings default
        $this->setDefaultMessage('Kindly confirm this fixing within 24 hours.');
        foreach ($this->prints('fixing', $id) as $response) {
            $response->assertSee('class="hv-message"', false)->assertSeeText('Kindly confirm this fixing within 24 hours.');
        }

        // the fixing's own message wins
        DB::table('tbl_fix_metal')->where('id', $id)->update(['print_message' => 'Thank you for your business.']);
        foreach ($this->prints('fixing', $id) as $response) {
            $response->assertSeeText('Thank you for your business.')->assertDontSeeText('Kindly confirm');
        }

        // cleared on purpose: no box at all
        DB::table('tbl_fix_metal')->where('id', $id)->update(['print_message' => '']);
        foreach ($this->prints('fixing', $id) as $response) {
            $response->assertDontSee('class="hv-message"', false)->assertDontSeeText('Kindly confirm');
        }

        // what an entry field leaves: the default text = follow the default, emptied = none
        $this->assertNull(HedgeVoucherMessage::toStored("Kindly confirm this fixing within 24 hours.\r\n"));
        $this->assertSame('', HedgeVoucherMessage::toStored(null));
        $this->assertSame('Other', HedgeVoucherMessage::toStored(' Other '));
    }

    public function test_a_hedged_invoice_of_two_metals_prints_one_voucher_with_a_line_per_fixing(): void
    {
        $invoice = $this->row('tbl_invoice', ['date' => date('Y-m-d'), 'party' => $this->party, 'currency' => 1, 'branch' => $this->branch,
            'invoicetype' => 1, 'invoicehedgetype' => 1, 'creator' => $this->admin->userid, 'print_message' => 'Invoice hedge message']);
        $gold = $this->fixing(['invoice_id' => $invoice, 'metal_type_id' => Metal::GOLD, 'pweight' => 100, 'amount' => 30000,
            'metalozrate' => 2540, 'metalgrate' => 300, 'fixingrefnumber' => 'Invoice #'.$invoice, 'memo' => 'Invoice #'.$invoice.' · Gold']);
        $this->fixing(['invoice_id' => $invoice, 'pweight' => 1000, 'amount' => 5860, 'metalgrate' => 5.86,
            'fixingrefnumber' => 'Invoice #'.$invoice, 'memo' => 'Invoice #'.$invoice.' · HV Silver']);

        $this->assertTrue(HedgeFixingVoucher::exists('invoice', $invoice));
        foreach ($this->prints('invoice', $invoice) as $response) {
            $response->assertSeeText('SFS'.str_pad((string) $gold, 10, '0', STR_PAD_LEFT))
                ->assertSeeTextInOrder(['1', 'GOLD', '100.000', '300.00', '30,000.00', '2', 'HV SILVER', '1,000.000', '5.86', '5,860.00'])
                ->assertSeeTextInOrder(['Total', '1,100.000', '35,860.00'])
                ->assertSeeTextInOrder(['Debited', 'AED 35,860.00', 'Credited', '100.000 GMS GOLD', 'Credited', '1,000.000 GMS HV SILVER'])
                ->assertSeeText('Invoice #'.$invoice)
                // the invoice owns the message of its hedge
                ->assertSeeText('Invoice hedge message');
        }

        // the fixing on its own prints just its line, with the invoice's message and date
        $this->actingAs($this->admin)->get('/admin/print/hedge-voucher/fixing/'.$gold)->assertOk()
            ->assertSeeText('Invoice hedge message')->assertDontSee('<td>HV SILVER</td>', false);
    }

    public function test_the_buttons_show_on_the_fixing_pages_only_with_a_fixing(): void
    {
        $id = $this->fixing();
        $this->actingAs($this->admin)->get('/viewfixing?id='.$id)->assertOk()
            ->assertSee(e(HedgeFixingVoucher::classicUrl('fixing', $id)), false)->assertSeeText('Print hedge voucher');
        $this->actingAs($this->admin)->get('/viewfixings')->assertOk()
            ->assertSee(e(HedgeFixingVoucher::classicUrl('fixing', $id)), false);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($this->admin)->test(ViewFixMetal::class, ['record' => $id])
            ->assertActionVisible('printHedgeVoucher');

        // an invoice without a hedge has no voucher
        $invoice = $this->row('tbl_invoice', ['date' => date('Y-m-d'), 'party' => $this->party, 'currency' => 1, 'branch' => $this->branch]);
        $this->assertFalse(HedgeFixingVoucher::exists('invoice', $invoice));
        $this->actingAs($this->admin)->get('/fixinghedgevoucher?source=invoice&id='.$invoice)->assertRedirect('/');
        $this->actingAs($this->admin)->get('/admin/print/hedge-voucher/invoice/'.$invoice)->assertNotFound();
    }

    public function test_a_role_needs_the_print_permission_and_its_own_fixing(): void
    {
        $user = $this->userWith([]);
        $id = $this->fixing(['creator' => $user->userid]);

        $this->actingAs($user)->get('/fixinghedgevoucher?source=fixing&id='.$id)->assertRedirect('/');
        $this->actingAs($user)->get('/admin/print/hedge-voucher/fixing/'.$id)->assertRedirect('/admin'); // the panel's print: back to the panel

        DB::table('tbl_role_permission')->insert(['role_id' => $user->role, 'permission' => 'fix_metal.print']);
        LegacyAccess::flush();
        $this->actingAs($user)->get('/fixinghedgevoucher?source=fixing&id='.$id)->assertOk()->assertSeeText('Sales Fixing Hedge Voucher');

        // someone else's fixing: only with "documents of all users"
        $other = $this->fixing();
        $this->actingAs($user)->get('/fixinghedgevoucher?source=fixing&id='.$other)->assertRedirect('/');

        // an invoice hedge needs invoice.print, not fix_metal.print
        $invoice = $this->row('tbl_invoice', ['date' => date('Y-m-d'), 'party' => $this->party, 'currency' => 1, 'branch' => $this->branch, 'creator' => $user->userid]);
        $this->fixing(['invoice_id' => $invoice, 'creator' => $user->userid]);
        $this->actingAs($user)->get('/fixinghedgevoucher?source=invoice&id='.$invoice)->assertRedirect('/');
    }

    public function test_saving_the_message_changes_nothing_else(): void
    {
        $this->setDefaultMessage('Default hedge text');

        // Classic Fix Metal: the same fixing with and without a message
        $post = fn (string $ref, array $extra) => $this->actingAs($this->admin)->post('/fixmetal?branch='.$this->branch, $extra + [
            'savefixmetal' => 1, 'fixingrefnumber' => $ref, 'typefixmetal' => 1, 'metalozrate' => 49.6, 'metalgrate' => 5.858839,
            'metalexchangerate' => 3.674, 'date' => date('d/m/Y'), 'party' => $this->party, 'currency' => 1, 'exchangeratefixmetal' => 1,
            'memo' => 'm', 'pweight' => self::GRAMS, 'amount' => self::AMOUNT, 'metal' => $this->silver, 'fixmetalbranch' => $this->branch,
        ])->assertRedirect('/viewfixings');
        $post('HV-A', []);
        $post('HV-B', ['print_message' => 'Own text']);
        $post('HV-C', ['print_message' => 'Default hedge text']);
        $post('HV-D', ['print_message' => '']);

        $rows = DB::table('tbl_fix_metal')->whereIn('fixingrefnumber', ['HV-A', 'HV-B', 'HV-C', 'HV-D'])->get()->keyBy('fixingrefnumber');
        $this->assertNull($rows['HV-A']->print_message);
        $this->assertSame('Own text', $rows['HV-B']->print_message);
        $this->assertNull($rows['HV-C']->print_message, 'the default text keeps following the default');
        $this->assertSame('', $rows['HV-D']->print_message, 'cleared = no message');
        $columns = fn (object $r) => array_diff_key((array) $r, array_flip(['id', 'fixingrefnumber', 'print_message', 'created_at', 'edited_at']));
        foreach (['HV-B', 'HV-C', 'HV-D'] as $ref) {
            $this->assertSame($columns($rows['HV-A']), $columns($rows[$ref]), $ref.': every other column as without a message');
            $this->assertSame((string) $rows['HV-A']->edited_at, (string) $rows[$ref]->edited_at, $ref.': not stamped as edited');
        }

        // Filament Edit Fixing (the View page's Edit modal): only print_message changes
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $before = (array) DB::table('tbl_fix_metal')->where('id', $rows['HV-A']->id)->first();
        Livewire::actingAs($this->admin)->test(ViewFixMetal::class, ['record' => $rows['HV-A']->id])
            ->mountAction('edit')
            ->assertSchemaStateSet(['print_message' => 'Default hedge text'])
            ->fillForm(['print_message' => 'Edited in the panel'])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $after = (array) DB::table('tbl_fix_metal')->where('id', $rows['HV-A']->id)->first();
        $this->assertSame('Edited in the panel', $after['print_message']);
        foreach (['type', 'pweight', 'amount', 'metalozrate', 'metalgrate', 'metal_type_id', 'party', 'currency', 'date'] as $column) {
            $this->assertEquals($before[$column], $after[$column], $column.' unchanged');
        }

        // a document: only print_message is written, its fixings and figures stay as they are
        $invoice = $this->row('tbl_invoice', ['date' => date('Y-m-d'), 'party' => $this->party, 'currency' => 1, 'branch' => $this->branch, 'total' => 123.45]);
        $fixing = $this->fixing(['invoice_id' => $invoice]);
        $invoiceBefore = (array) DB::table('tbl_invoice')->where('id', $invoice)->first();
        $fixingBefore = (array) DB::table('tbl_fix_metal')->where('id', $fixing)->first();
        HedgeVoucherMessage::store('tbl_invoice', $invoice, 'Doc text');
        $invoiceAfter = (array) DB::table('tbl_invoice')->where('id', $invoice)->first();
        $this->assertSame('Doc text', $invoiceAfter['print_message']);
        unset($invoiceAfter['print_message'], $invoiceBefore['print_message']);
        $this->assertSame($invoiceBefore, $invoiceAfter, 'edited_at and every figure unchanged');
        $this->assertSame($fixingBefore, (array) DB::table('tbl_fix_metal')->where('id', $fixing)->first());
    }

    public function test_the_entry_forms_and_settings_carry_the_message_field(): void
    {
        $this->setDefaultMessage('Default hedge text');

        $this->actingAs($this->admin)->get('/fixmetal?branch='.$this->branch)->assertOk()
            ->assertSee('name="print_message"', false)->assertSeeText('Default hedge text');
        $this->actingAs($this->admin)->get('/enterbill?branch='.$this->branch)->assertOk()
            ->assertSee('data-hedge="#billhedgetype"', false);
        $this->actingAs($this->admin)->get('/createinvoice?branch='.$this->branch)->assertOk()
            ->assertSee('data-hedge="#invoicehedgetype"', false);
        $this->actingAs($this->admin)->get('/generalset')->assertOk()
            ->assertSee('name="hedge_voucher_message"', false)->assertSeeText('Default hedge text');
    }

    private function userWith(array $permissions): User
    {
        $role = Role::create(['name' => 'HV test role', 'allowedurls' => 'viewfixings,viewfixing']);
        foreach ($permissions as $permission) {
            DB::table('tbl_role_permission')->insert(['role_id' => $role->id, 'permission' => $permission]);
        }

        return User::create([
            'username' => 'hv.test', 'useremail' => 'hv.test@example.com', 'password' => Hash::make('secret'),
            'role' => $role->id, 'branch' => 0, 'deleted' => 0, 'last_activity' => now(),
            'ipv4' => '', 'info' => '', 'notes' => '', 'color' => '', 'dppicid' => 0,
        ]);
    }
}
