<?php

namespace Tests\Feature;

use App\Filament\Resources\Bills\Pages\ViewBill;
use App\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Parties\Pages\ListParties;
use App\Filament\Resources\SalesReturns\Pages\ViewSalesReturn;
use App\Filament\Resources\TransactionCurrencies\Pages\ViewTransactionCurrency;
use App\Filament\Resources\TransactionMetals\Pages\ViewTransactionMetal;
use App\Models\Party;
use App\Models\User;
use App\Support\Attachments;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * Attachments in the Filament panel (DocumentViewActions::attachments(), App\Support\Attachments): upload,
 * list, download (/admin/download/attachment/<type>/<id>/<name>) and delete, in the same folders as the
 * classic modal (modals/modalattachment, ajax/ajaxgetattachmentpath, ajax/ajaxdeleteattachment,
 * /downloadattachment), so a file added in one UI shows in the other.
 *
 * The local disk points at a throw-away folder, so nothing is written to storage/app/private/attachments.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/FilamentAttachmentsTest.php
 */
class FilamentAttachmentsTest extends TestCase
{
    use InsertsLegacyRows;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private User $admin;

    private int $branch;

    private int $party;

    private string $disk;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        LegacyAccess::flush();
        // the "local" disk on a folder of its own (not Storage::fake('local'): its shared folder is wiped
        // by any other test run calling it at the same time), removed again in tearDown()
        $this->disk = storage_path('framework/testing/disks/attachments-'.bin2hex(random_bytes(6)));
        Storage::set('local', Storage::createLocalDriver(['root' => $this->disk]));
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->admin = User::where('role', 1)->firstOrFail();
        $this->branch = (int) DB::table('tbl_branch')->min('id');
        $this->party = $this->row('tbl_party', ['party_name' => 'Attachment Party', 'contact_number' => '971-4-'.random_int(1000000, 9999999), 'type' => 2, 'currency' => 1, 'branch' => $this->branch]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        BalanceCache::flush();
        File::deleteDirectory($this->disk);

        parent::tearDown();
    }

    private function bill(): int
    {
        return $this->row('tbl_bill', ['party' => $this->party, 'branch' => $this->branch, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1, 'creator' => (int) $this->admin->userid]);
    }

    private static function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }

    private function clerk(string $allowedurls): User
    {
        $role = $this->row('tbl_role', ['name' => 'Attachment role '.random_int(1000, 9999), 'allowedurls' => $allowedurls]);
        $user = $this->admin->replicate();
        $user->forceFill(['username' => 'att-clerk-'.$role, 'useremail' => 'att-clerk-'.$role.'@example.com', 'role' => $role, 'branch' => $this->branch, 'password' => bcrypt('x')])->save();
        LegacyAccess::flush();

        return $user;
    }

    public function test_upload_in_filament_lands_in_the_classic_folder_and_classic_lists_and_downloads_it(): void
    {
        $bill = $this->bill();

        Livewire::actingAs($this->admin)->test(ViewBill::class, ['record' => $bill])
            ->assertActionVisible('attachments')
            ->callAction('attachments', data: ['files' => [
                UploadedFile::fake()->createWithContent('supplier-bill.pdf', self::pdf()),
                UploadedFile::fake()->createWithContent('photo.png', base64_decode(self::PNG)),
            ]])
            ->assertHasNoActionErrors()
            ->assertNotified('2 attachments uploaded');

        // where the classic modal stores them: attachments/bills/<id>/<original name>
        Storage::disk('local')->assertExists('attachments/bills/'.$bill.'/supplier-bill.pdf');
        Storage::disk('local')->assertExists('attachments/bills/'.$bill.'/photo.png');

        // the classic modal lists them (ajax/ajaxgetattachmentpath) and downloads them
        $this->actingAs($this->admin)->post('/ajax/ajaxgetattachmentpath', ['id' => $bill, 'type' => 3])
            ->assertOk()->assertSee('supplier-bill.pdf')->assertSee('photo.png');
        $this->actingAs($this->admin)->get('/downloadattachment?file='.urlencode($bill.'/supplier-bill.pdf').'&type=3')
            ->assertOk()->assertDownload('supplier-bill.pdf');

        // the panel lists them with its own download link
        $files = Attachments::files(3, $bill);
        $this->assertSame(['photo.png', 'supplier-bill.pdf'], collect($files)->pluck('name')->sort()->values()->all());
        $this->assertStringContainsString('/admin/download/attachment/3/'.$bill.'/', $files[0]['url']);
        $this->assertStringNotContainsString('downloadattachment', $files[0]['url']);
    }

    public function test_the_modal_has_no_classic_link_and_refuses_other_file_types(): void
    {
        $bill = $this->bill();
        Storage::disk('local')->put('attachments/bills/'.$bill.'/kept.pdf', self::pdf());

        Livewire::actingAs($this->admin)->test(ViewBill::class, ['record' => $bill])
            ->mountAction('attachments')
            ->assertMountedActionModalSee('kept.pdf')
            ->assertMountedActionModalSeeHtml('/admin/download/attachment/3/'.$bill.'/kept.pdf')
            ->assertMountedActionModalSeeHtml('deleteAttachment')
            ->assertMountedActionModalSeeHtml("mountAction('deleteAttachment', JSON.parse('{\\u0022name\\u0022:\\u0022kept.pdf\\u0022}')")
            ->assertMountedActionModalDontSee('classic list page')
            ->assertMountedActionModalDontSeeHtml('/viewbills')
            ->assertMountedActionModalDontSeeHtml('/downloadattachment');

        Livewire::actingAs($this->admin)->test(ViewBill::class, ['record' => $bill])
            ->callAction('attachments', data: ['files' => [UploadedFile::fake()->createWithContent('notes.txt', 'just text')]])
            ->assertHasActionErrors();

        $this->assertSame(['attachments/bills/'.$bill.'/kept.pdf'], Storage::disk('local')->files('attachments/bills/'.$bill));
    }

    public function test_delete_in_filament_removes_the_classic_file(): void
    {
        $bill = $this->bill();
        Storage::disk('local')->put('attachments/bills/'.$bill.'/old.pdf', self::pdf());
        Storage::disk('local')->put('attachments/bills/'.$bill.'/keep.pdf', self::pdf());

        Livewire::actingAs($this->admin)->test(ViewBill::class, ['record' => $bill])
            ->callAction([TestAction::make('attachments'), TestAction::make('deleteAttachment')->arguments(['name' => 'old.pdf'])])
            ->assertNotified('Attachment deleted');

        Storage::disk('local')->assertMissing('attachments/bills/'.$bill.'/old.pdf');
        Storage::disk('local')->assertExists('attachments/bills/'.$bill.'/keep.pdf');

        // a name leaving the folder deletes nothing
        $this->assertFalse(Attachments::deleteFile(3, $bill, '../'.$bill.'/keep.pdf'));
        Storage::disk('local')->assertExists('attachments/bills/'.$bill.'/keep.pdf');
    }

    public function test_classic_upload_and_delete_still_work_and_show_in_the_panel(): void
    {
        $bill = $this->bill();

        $this->actingAs($this->admin)->from('/viewbills')->post('/modals/modalattachment', [
            'attachmentitemid' => $bill, 'attachmenttype' => 3,
            'file' => [UploadedFile::fake()->createWithContent('classic.pdf', self::pdf())],
        ])->assertRedirect('/viewbills');
        Storage::disk('local')->assertExists('attachments/bills/'.$bill.'/classic.pdf');
        $this->assertSame(['classic.pdf'], collect(Attachments::files(3, $bill))->pluck('name')->all());

        // a refused extension stores nothing (as before)
        $this->actingAs($this->admin)->from('/viewbills')->post('/modals/modalattachment', [
            'attachmentitemid' => $bill, 'attachmenttype' => 3,
            'file' => [UploadedFile::fake()->createWithContent('notes.txt', 'text')],
        ])->assertRedirect();
        Storage::disk('local')->assertMissing('attachments/bills/'.$bill.'/notes.txt');

        $this->actingAs($this->admin)->post('/ajax/ajaxdeleteattachment', ['path' => $bill.'/classic.pdf', 'type' => 3])->assertOk();
        Storage::disk('local')->assertMissing('attachments/bills/'.$bill.'/classic.pdf');
        $this->assertSame(0, Attachments::count(3, $bill));
    }

    public function test_panel_download_route_checks_the_page_permission(): void
    {
        $bill = $this->bill();
        Storage::disk('local')->put('attachments/bills/'.$bill.'/scan.pdf', self::pdf());
        $url = Attachments::downloadUrl(3, $bill, 'scan.pdf');
        $this->assertSame(url('/admin/download/attachment/3/'.$bill.'/scan.pdf'), $url);

        $this->actingAs($this->admin)->get($url)->assertOk()->assertDownload('scan.pdf');
        $this->actingAs($this->admin)->get('/admin/download/attachment/3/'.$bill.'/missing.pdf')->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/download/attachment/99/'.$bill.'/scan.pdf')->assertForbidden();

        // a role without the bills list may not download bill attachments; one with it may
        $this->actingAs($this->clerk('viewinvoices.php'))->get($url)->assertForbidden();
        $this->actingAs($this->clerk('viewbills.php'))->get($url)->assertOk();

        auth()->logout();
        $this->get($url)->assertRedirect();
    }

    public function test_every_document_view_page_offers_the_attachments_action(): void
    {
        $pages = [
            ViewExpense::class => ['tbl_expense_main', 2],
            ViewInvoice::class => ['tbl_invoice', 7],
            ViewTransactionCurrency::class => ['tbl_transaction_currency', 5],
            ViewTransactionMetal::class => ['tbl_transaction_metal_main', 6],
        ];

        $checked = 0;
        foreach ($pages as $page => [$table, $type]) {
            $columns = array_column(DB::select("show columns from {$table}"), 'Field');
            $id = $this->row($table, array_intersect_key([
                'party' => $this->party, 'branch' => $this->branch, 'date' => date('Y-m-d'), 'currency' => 1,
                'exchangerate' => 1, 'creator' => (int) $this->admin->userid, 'type' => 1,
            ], array_flip($columns)));
            Storage::disk('local')->put('attachments/'.Attachments::folder($type).'/'.$id.'/view-page.pdf', self::pdf());

            $component = Livewire::actingAs($this->admin)->test($page, ['record' => $id]);
            $this->assertNotNull($component->instance(), $page.' did not open');
            $component->assertSuccessful();
            $component->assertActionVisible('attachments')
                ->mountAction('attachments')
                ->assertMountedActionModalSee('view-page.pdf')
                ->assertMountedActionModalSeeHtml('/admin/download/attachment/'.$type.'/'.$id.'/view-page.pdf');
            $checked++;
        }

        $this->assertSame(4, $checked);
    }

    public function test_parties_orders_and_sales_returns_use_their_own_folders(): void
    {
        $party = Party::query()->findOrFail($this->party);

        Livewire::actingAs($this->admin)->test(ListParties::class)
            ->callTableAction('attachments', $party, data: ['files' => [UploadedFile::fake()->createWithContent('trn-certificate.pdf', self::pdf())]])
            ->assertHasNoTableActionErrors();
        Storage::disk('local')->assertExists('attachments/parties/'.$this->party.'/trn-certificate.pdf');
        $this->actingAs($this->admin)->post('/ajax/ajaxgetattachmentpath', ['id' => $this->party, 'type' => 4])->assertSee('trn-certificate.pdf');

        $order = $this->row('tbl_order', ['party' => $this->party, 'branch' => $this->branch, 'date' => date('Y-m-d'), 'creator' => (int) $this->admin->userid]);
        Livewire::actingAs($this->admin)->test(ListOrders::class)
            ->callTableAction('attachments', (string) $order, data: ['files' => [UploadedFile::fake()->createWithContent('order-sketch.png', base64_decode(self::PNG))]])
            ->assertHasNoTableActionErrors();
        Storage::disk('local')->assertExists('attachments/orders/'.$order.'/order-sketch.png');

        // a sales return keeps its files apart from the invoice with the same id (type 8)
        $return = $this->row('tbl_sales_return', ['party' => $this->party, 'branch' => $this->branch, 'date' => date('Y-m-d'), 'currency' => 1, 'exchangerate' => 1, 'creator' => (int) $this->admin->userid]);
        Storage::disk('local')->put('attachments/invoices/'.$return.'/invoice-file.pdf', self::pdf());
        Livewire::actingAs($this->admin)->test(ViewSalesReturn::class, ['record' => $return])
            ->callAction('attachments', data: ['files' => [UploadedFile::fake()->createWithContent('credit-note.pdf', self::pdf())]])
            ->assertHasNoActionErrors();
        Storage::disk('local')->assertExists('attachments/salesreturns/'.$return.'/credit-note.pdf');
        $this->assertSame(['credit-note.pdf'], collect(Attachments::files(8, $return))->pluck('name')->all());
    }
}
