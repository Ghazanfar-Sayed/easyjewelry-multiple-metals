<?php

namespace Tests\Feature;

use App\Exceptions\ClosedPeriodException;
use App\Filament\Pages\Reports\CorporateTax;
use App\Models\User;
use App\Services\CorporateTaxService;
use App\Services\SiteConfig;
use App\Support\ClosingDate;
use Filament\Facades\Filament;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * UAE Corporate Tax: the figures read from the books and the provision journal
 * (CorporateTaxService::post(), /corporatetaxpost, the panel's Post provision action).
 * FY 2041 (Jan–Dec), which has no other documents: 500,000 of other income journaled into a bank.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/CorporateTaxPostingTest.php
 */
class CorporateTaxPostingTest extends TestCase
{
    use InsertsLegacyRows;

    private const YEAR = 2041;

    private User $admin;

    private int $branch;

    private CorporateTaxService $service;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        $this->withoutMiddleware(VerifyCsrfToken::class);
        $this->admin = User::where('role', 1)->firstOrFail();
        $this->actingAs($this->admin);
        DB::table('tbl_config')->where('id', 1)->update(['ct_year_start_month' => 1, 'ct_trn' => '100999888700003']);
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        $this->branch = (int) DB::table('tbl_branch')->orderBy('id')->value('id');
        $income = $this->row('tbl_account', ['name' => 'CT Test Income', 'type' => 4, 'currency' => 1, 'branch' => $this->branch]);
        $bank = $this->row('tbl_account', ['name' => 'CT Test Bank', 'type' => 1, 'currency' => 1, 'branch' => $this->branch]);
        $this->journal($income, $bank, 500000, '2041-06-30');

        $this->service = new CorporateTaxService;
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();
        ClosingDate::instance()->refresh();

        parent::tearDown();
    }

    /** A base-currency journal: $from credited, $to debited. */
    private function journal(int $from, int $to, float $amount, string $date): int
    {
        return $this->row('tbl_journal', ['date' => $date, 'from_account' => $from, 'to_account' => $to, 'from_party' => 0, 'to_party' => 0,
            'currency' => 1, 'exchangerate' => 1, 'amount' => $amount, 'memo' => 'CT test', 'branch' => $this->branch, 'creator' => $this->admin->userid]);
    }

    private function provisions(): \Illuminate\Support\Collection
    {
        return DB::table('tbl_journal')->where('memo', 'Corporate Tax provision FY '.self::YEAR)->get();
    }

    private function audits(int $journal): array
    {
        return DB::table('tbl_journal_audit')->where('journal_id', $journal)->orderBy('id')->pluck('action')->all();
    }

    public function test_the_books_give_revenue_profit_and_the_ct_due(): void
    {
        $ct = $this->service->compute(self::YEAR);
        $this->assertSame(['2041-01-01', '2041-12-31'], [$ct['period_from'], $ct['period_to']]);
        $this->assertSame(500000.0, $ct['revenue']);
        $this->assertSame(500000.0, $ct['accounting_profit']);
        $this->assertSame(0.0, $ct['ct_expense_addback']);
        $this->assertSame(11250.0, $ct['ct_due']);
    }

    public function test_the_ct_expense_account_is_added_back(): void
    {
        $expense = $this->service->ensureAccount(CorporateTaxService::EXPENSE_ACCOUNT, CorporateTaxService::EXPENSE_TYPE);
        $payable = $this->service->ensureAccount(CorporateTaxService::PAYABLE_ACCOUNT, CorporateTaxService::PAYABLE_TYPE);
        $this->journal($payable, $expense, 7000, '2041-03-31');
        $this->journal($payable, $expense, 3000, '2040-12-31'); // the year before: not in this period

        $ct = $this->service->compute(self::YEAR);
        $this->assertSame(493000.0, $ct['accounting_profit']);
        $this->assertSame(7000.0, $ct['ct_expense_addback']);
        $this->assertSame(500000.0, $ct['taxable_income']);
        $this->assertSame(11250.0, $ct['ct_due']);
    }

    public function test_posting_creates_one_journal_and_re_posting_updates_it(): void
    {
        $result = $this->service->post(self::YEAR, (int) $this->admin->userid);
        $this->assertSame('created', $result['action']);

        $journals = $this->provisions();
        $this->assertCount(1, $journals);
        $journal = $journals->first();
        $expense = $this->service->accountId(CorporateTaxService::EXPENSE_ACCOUNT, CorporateTaxService::EXPENSE_TYPE);
        $payable = $this->service->accountId(CorporateTaxService::PAYABLE_ACCOUNT, CorporateTaxService::PAYABLE_TYPE);
        $this->assertSame(['2041-12-31', $expense, $payable, 11250.0, $this->branch],
            [(string) $journal->date, (int) $journal->to_account, (int) $journal->from_account, (float) $journal->amount, (int) $journal->branch]);
        $this->assertSame(['Added'], $this->audits((int) $journal->id));

        $saved = $this->service->find(self::YEAR);
        $this->assertSame([(int) $journal->id, 11250.0, (int) $this->admin->userid], [(int) $saved->journal_id, (float) $saved->ct_due, (int) $saved->posted_by]);
        $this->assertNotNull($saved->posted_at);

        // the provision is in the books now, and the add-back cancels it: re-posting gives the same CT
        $ct = $this->service->compute(self::YEAR);
        $this->assertSame([488750.0, 11250.0, 11250.0], [$ct['accounting_profit'], $ct['ct_expense_addback'], $ct['ct_due']]);
        $result = $this->service->post(self::YEAR, (int) $this->admin->userid);
        $this->assertSame(['updated', (int) $journal->id], [$result['action'], $result['journal_id']]);
        $this->assertCount(1, $this->provisions());
        $this->assertSame(11250.0, (float) $this->provisions()->first()->amount);

        // a new add-back: the same journal takes the new amount
        $this->service->post(self::YEAR, (int) $this->admin->userid, ['addbacks' => [['description' => 'Fines', 'amount' => 100000]]]);
        $this->assertCount(1, $this->provisions());
        $this->assertSame(20250.0, (float) $this->provisions()->first()->amount);
        // (the re-post that changed nothing wrote no audit entry: JournalAuditService skips an edit without changes)
        $this->assertSame(['Added', 'Edited'], $this->audits((int) $journal->id));
        $this->assertCount(1, json_decode((string) $this->service->find(self::YEAR)->addbacks, true));
    }

    public function test_a_nil_ct_due_deletes_the_journal(): void
    {
        $journal = $this->service->post(self::YEAR, (int) $this->admin->userid)['journal_id'];

        $result = $this->service->post(self::YEAR, (int) $this->admin->userid, ['deductions' => [['description' => 'Exempt income', 'amount' => 500000]]]);
        $this->assertSame(['deleted', null], [$result['action'], $result['journal_id']]);
        $this->assertCount(0, $this->provisions());
        $this->assertSame(['Added', 'Deleted'], $this->audits($journal));
        $saved = $this->service->find(self::YEAR);
        $this->assertNull($saved->journal_id);
        $this->assertSame(0.0, (float) $saved->ct_due);
    }

    public function test_a_closed_period_is_refused(): void
    {
        // closed up to the last 31/12 that has passed: FY 2024 ends inside it
        DB::table('tbl_config')->where('id', 1)->update(['closing_date' => '12-31']);
        app(SiteConfig::class)->refresh();

        try {
            $this->service->post(2024, (int) $this->admin->userid);
            $this->fail('A provision dated in a closed period was posted.');
        } catch (ClosedPeriodException) {
            $this->assertSame(0, DB::table('tbl_journal')->where('memo', 'Corporate Tax provision FY 2024')->count());
        }

        $this->post('/corporatetaxpost', ['year' => 2024])->assertRedirect('/corporatetax?year=2024')->assertSessionHas('swal');
        $this->assertSame(0, DB::table('tbl_journal')->where('memo', 'Corporate Tax provision FY 2024')->count());
    }

    public function test_the_classic_page_saves_the_draft_and_posts(): void
    {
        $this->get('/corporatetax?year='.self::YEAR)->assertOk()
            ->assertSee('Corporate Tax computation — FY 2041')->assertSee('100999888700003')
            ->assertSee(CorporateTaxService::SBR_NOT_AVAILABLE)->assertSee('Not posted')->assertSee('Post provision');

        $this->post('/corporatetax', ['year' => self::YEAR, 'losses_bf' => '100000', 'addbacks' => [['description' => 'Fines', 'amount' => '5000']], 'deductions' => [['description' => '', 'amount' => '']]])
            ->assertRedirect('/corporatetax?year='.self::YEAR);
        $saved = $this->service->find(self::YEAR);
        $this->assertSame([100000.0, 5000.0, null], [(float) $saved->losses_bf, (float) $saved->addbacks_total, $saved->posted_at]);

        // 500,000 + 5,000 − 100,000 = 405,000 → 2,700
        $this->post('/corporatetaxpost', ['year' => self::YEAR, 'losses_bf' => '100000', 'addbacks' => [['description' => 'Fines', 'amount' => '5000']]])
            ->assertRedirect('/corporatetax?year='.self::YEAR);
        $this->assertSame(2700.0, (float) $this->provisions()->first()->amount);

        $this->get('/corporatetaxprint?year='.self::YEAR)->assertOk()->assertSee('Fines')->assertSee('2,700.00');
    }

    public function test_a_non_admin_cannot_post(): void
    {
        $role = $this->row('tbl_role', ['allowedurls' => 'vatreport.php']);
        $clerk = $this->admin->replicate();
        $clerk->userid = $this->admin->userid;
        $clerk->role = $role;
        $this->actingAs($clerk);

        $this->get('/corporatetax?year='.self::YEAR)->assertOk()->assertDontSee('formaction="'.url('/corporatetaxpost').'"', false);
        $this->post('/corporatetaxpost', ['year' => self::YEAR])->assertForbidden();
        $this->assertCount(0, $this->provisions());

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($clerk)->test(CorporateTax::class)->assertActionHidden('postProvision');
        $this->assertCount(0, $this->provisions());
    }

    public function test_the_panel_page_posts_the_provision(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(CorporateTax::class)
            ->set('year', self::YEAR)
            ->assertSee('Corporate Tax computation — FY 2041')
            ->assertSee('11,250.00')
            ->callAction('postProvision')
            ->assertHasNoActionErrors();

        $this->assertCount(1, $this->provisions());
        $this->assertSame(11250.0, (float) $this->provisions()->first()->amount);
    }
}
