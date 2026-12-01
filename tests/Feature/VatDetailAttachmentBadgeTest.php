<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports\VatReportDetail;
use App\Models\User;
use App\Support\Attachments;
use App\Support\BalanceCache;
use App\Support\LegacyAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * VAT report detail (Classic /vatreportdetail, panel VatReportDetail): the "No Attachment" badge of a
 * taxed bill / expense goes once the document has a file. It used to look in storage/app/attachments,
 * while the attachment pages store under the local disk (storage/app/private/attachments), so every
 * row said "No Attachment". Now both UIs count with App\Support\Attachments.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php tests/Feature/VatDetailAttachmentBadgeTest.php
 */
class VatDetailAttachmentBadgeTest extends TestCase
{
    use InsertsLegacyRows;

    private const DATE = '2031-07-09';

    private int $branch;

    private int $bill;

    private int $expense;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        BalanceCache::flush();
        LegacyAccess::flush();

        $this->branch = $this->row('tbl_branch', ['name' => 'Badge Branch']);
        $party = $this->row('tbl_party', ['party_name' => 'Badge Supplier', 'contact_number' => '971-4-'.random_int(1000000, 9999999), 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->bill = $this->row('tbl_bill', ['party' => $party, 'branch' => $this->branch, 'date' => self::DATE, 'billtax' => 1, 'billtype' => 2, 'exchangerate' => 1, 'total' => 105, 'subtotal' => 100]);
        $this->expense = $this->row('tbl_expense_main', ['branch' => $this->branch, 'date' => self::DATE, 'taxtype' => 1, 'exchangerate' => 1, 'total' => 52.5, 'subtotal' => 50]);
    }

    protected function tearDown(): void
    {
        foreach ([[3, $this->bill], [2, $this->expense]] as [$type, $id]) {
            if (($dir = Attachments::dir($type, $id)) !== null) {
                Storage::disk('local')->deleteDirectory($dir);
            }
        }
        DB::rollBack();

        parent::tearDown();
    }

    private function descriptions(int $type): string
    {
        return implode(' | ', array_map(fn ($row) => json_encode($row), VatReportDetail::build($type, self::DATE, self::DATE, $this->branch)));
    }

    public function test_the_badge_goes_once_the_document_has_a_file_in_both_uis(): void
    {
        $admin = User::where('role', 1)->firstOrFail();
        $classic = fn (int $type) => $this->actingAs($admin)->get('/vatreportdetail?fromdate='.self::DATE.'&todate='.self::DATE.'&branch='.$this->branch.'&type='.$type)->assertOk();

        $this->assertStringContainsString('No Attachment', $this->descriptions(2));
        $this->assertStringContainsString('No Attachment', $this->descriptions(3));
        $classic(2)->assertSee('No Attachment', false);

        Attachments::store(3, $this->bill, UploadedFile::fake()->create('bill.pdf', 1, 'application/pdf'));
        Attachments::store(2, $this->expense, UploadedFile::fake()->create('expense.pdf', 1, 'application/pdf'));

        $this->assertStringNotContainsString('No Attachment', $this->descriptions(2));
        $this->assertStringNotContainsString('No Attachment', $this->descriptions(3));
        $classic(2)->assertDontSee('No Attachment', false);
        $classic(3)->assertDontSee('No Attachment', false);
    }
}
