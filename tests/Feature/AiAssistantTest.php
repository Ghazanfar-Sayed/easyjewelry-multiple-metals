<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiReports;
use App\Services\Ai\AiSettings;
use App\Services\Ai\KnowledgeGraph;
use App\Services\Ai\KnowledgeGraphBuilder;
use App\Services\Ai\ResultStore;
use App\Services\Ai\SqlGuard;
use App\Services\Ai\ToolRegistry;
use App\Services\Ai\Tools\ToolContext;
use App\Services\Ai\UsageMeter;
use App\Services\SiteConfig;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\InsertsLegacyRows;
use Tests\TestCase;

/**
 * AI Assistant: the SQL guard, the knowledge graph, the agent loop (with a scripted client, so no
 * network call and no cost), the spending caps, the branch limit, reports and settings.
 *
 * Runs against the development MySQL database inside a transaction that is always rolled back:
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/AiAssistantTest.php
 */
class AiAssistantTest extends TestCase
{
    use InsertsLegacyRows;

    private User $admin;

    private ScriptedAiClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        DB::beginTransaction();
        config(['legacy.branch_limit' => 100, 'ai.api_key' => 'test-key']);

        DB::table('tbl_config')->where('id', 1)->update([
            'ai_enabled' => 1, 'ai_model' => 'claude-opus-5-5', 'ai_effort' => 'low',
            'ai_monthly_budget' => 0, 'ai_user_monthly_budget' => 0, 'ai_turn_budget' => 0,
            'ai_hide_personal' => 1, 'ai_blocked_columns' => null, 'ai_policy_text' => 'Never reveal customer phone numbers.',
        ]);
        app(SiteConfig::class)->refresh();

        $this->admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $this->actingAs($this->admin);

        $this->client = new ScriptedAiClient;
        $this->app->instance(AiClient::class, $this->client);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        app(SiteConfig::class)->refresh();

        parent::tearDown();
    }

    public function test_sql_guard_allows_reads_and_refuses_everything_else(): void
    {
        $guard = new SqlGuard;

        $this->assertSame('SELECT id, total FROM tbl_invoice LIMIT 101', $guard->check('SELECT id, total FROM tbl_invoice', 100));
        $this->assertSame('SELECT id FROM tbl_invoice LIMIT 11', $guard->check('SELECT id FROM tbl_invoice LIMIT 500;', 10));
        $this->assertStringEndsWith('LIMIT 3', $guard->check('WITH x AS (SELECT party, SUM(total) t FROM tbl_invoice GROUP BY party) SELECT party, t FROM x ORDER BY t DESC LIMIT 3', 100));
        $guard->check('SELECT COUNT(*) AS n, SUM(subtotal * exchangerate) AS v FROM tbl_invoice', 100);
        $guard->check("SELECT REPLACE(party_name, 'a', 'b') AS n FROM tbl_party", 100);

        foreach ([
            'UPDATE tbl_invoice SET total = 0',
            'SELECT id FROM tbl_invoice; DELETE FROM tbl_invoice',
            'SELECT * FROM tbl_invoice',
            'SELECT i.* FROM tbl_invoice i',
            'SELECT password FROM tbl_user',
            'SELECT party_name, contact_number FROM tbl_party',   // personal data hidden
            'SELECT closing_password FROM tbl_config',            // blocked table
            'SELECT id FROM tbl_invoice_audit',
            'SELECT id FROM sessions',
            'SELECT id FROM tbl_invoice INTO OUTFILE "/tmp/x"',
            'SELECT SLEEP(5) FROM tbl_invoice',
            'SELECT id FROM tbl_invoice /* x */',
            'SELECT table_name FROM information_schema.tables',
            'SELECT id FROM tbl_invoice FOR UPDATE',
        ] as $sql) {
            try {
                $guard->check($sql, 100);
                $this->fail('Not refused: '.$sql);
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }

        // a SELECT really runs, read only, and is cut at the row limit
        $result = $guard->run('SELECT id FROM tbl_item', 2);
        $this->assertSame(['id'], $result['columns']);
        $this->assertLessThanOrEqual(2, count($result['rows']));
    }

    public function test_settings_blocks_extra_columns(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['ai_blocked_columns' => 'unitmaking, tbl_party.description']);
        app(SiteConfig::class)->refresh();

        $this->expectException(RuntimeException::class);
        (new SqlGuard)->check('SELECT barcode, unitmaking FROM tbl_item_barcode', 10);
    }

    public function test_knowledge_graph_holds_tables_joins_and_pages_without_secrets(): void
    {
        (new KnowledgeGraphBuilder)->build();

        $index = KnowledgeGraph::tableIndex();
        $this->assertStringContainsString('tbl_invoice (', $index);
        $this->assertStringNotContainsString('tbl_config', $index);
        $this->assertStringNotContainsString('tbl_token_auth', $index);
        $this->assertStringNotContainsString('password', $index);
        $this->assertStringNotContainsString('contact_number', $index); // "Hide personal data" is on

        $this->assertSame(['tbl_invoice_details.invoice_id = tbl_invoice.id', 'tbl_invoice.party = tbl_party.id'], KnowledgeGraph::joinPath('tbl_invoice_details', 'tbl_party'));

        $hits = KnowledgeGraph::searchGuide('how do I add a new customer');
        $this->assertNotEmpty($hits);
        $this->assertSame('Add Party', $hits[0]['title']);

        $rules = array_filter(KnowledgeGraph::searchGuide('how is the profit and loss calculated'), fn ($h) => $h['type'] === 'rule' || str_contains($h['title'], 'Profit'));
        $this->assertNotEmpty($rules);
    }

    public function test_agent_runs_a_tool_then_answers_and_meters_every_call(): void
    {
        $this->client->script = [
            self::response([['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'business_summary', 'input' => ['from' => '2026-01-01', 'to' => '2026-01-31', 'branch' => null]]], 'tool_use', 3000, 120, 0, 6000),
            self::response([['type' => 'text', 'text' => 'Sales were **fine** in January.']], 'end_turn', 800, 60, 6000, 0),
        ];

        $response = $this->postJson('/ai/chat', ['message' => 'How did January go?']);
        $response->assertOk();
        $stream = $response->streamedContent();

        $this->assertStringContainsString('event: status', $stream);
        $this->assertStringContainsString('event: delta', $stream);
        $this->assertStringContainsString('Sales were **fine** in January.', $stream);
        $this->assertStringContainsString('event: done', $stream);

        $conversation = DB::table('tbl_ai_conversation')->where('userid', $this->admin->userid)->orderByDesc('id')->first();
        $this->assertSame('How did January go?', $conversation->title);
        $this->assertSame(['user', 'assistant', 'user', 'assistant'], DB::table('tbl_ai_message')->where('conversation_id', $conversation->id)->orderBy('id')->pluck('role')->all());

        // the request prefix: strict tools, cached system with the policy, the context line in the question
        $first = $this->client->requests[0];
        $this->assertSame('claude-opus-5-5', $first['model']);
        $this->assertSame(['type' => 'ephemeral', 'ttl' => '1h'], end($first['system'])['cacheControl']);
        $this->assertStringContainsString('Never reveal customer phone numbers.', end($first['system'])['text']);
        $this->assertStringContainsString('[context: today', $first['messages'][array_key_last($first['messages'])]['content'][0]['text']);
        $this->assertTrue($first['tools'][0]['strict']);

        // the second call carries the tool result back, after the assistant turn stored verbatim
        $second = $this->client->requests[1];
        $last = $second['messages'][array_key_last($second['messages'])];
        $this->assertSame('tool_result', $last['content'][0]['type']);
        $this->assertSame('tu_1', $last['content'][0]['tool_use_id']);

        // priced per call: 3000 in, 120 out, 6000 written to the 5-minute cache, then 800 in, 60 out, 6000 read
        $usage = DB::table('tbl_ai_usage')->where('conversation_id', $conversation->id)->orderBy('id')->get();
        $this->assertCount(2, $usage);
        $this->assertEqualsWithDelta((3000 * 4 + 120 * 20 + 6000 * 5) / 1e6, (float) $usage[0]->cost_usd, 1e-6);
        $this->assertEqualsWithDelta((800 * 4 + 60 * 20 + 6000 * 0.2) / 1e6, (float) $usage[1]->cost_usd, 1e-6);
        $this->assertEqualsWithDelta((float) $usage->sum('cost_usd'), (float) DB::table('tbl_ai_conversation')->where('id', $conversation->id)->value('total_cost'), 1e-6);

        // the chat history shows question + answer
        $turns = $this->getJson('/ai/conversations/'.$conversation->id)->assertOk()->json('turns');
        $this->assertSame('Sales were **fine** in January.', $turns[0]['answer']);

        (new ResultStore((int) $conversation->id))->forgetAll(); // the rows are rolled back, the files are not
    }

    public function test_monthly_cap_stops_before_any_model_call(): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['ai_user_monthly_budget' => 0.01]);
        app(SiteConfig::class)->refresh();
        DB::table('tbl_ai_usage')->insert(['userid' => $this->admin->userid, 'model' => 'claude-opus-5-5', 'cost_usd' => 0.02, 'created_at' => now()]);

        $stream = $this->postJson('/ai/chat', ['message' => 'Anything'])->streamedContent();

        $this->assertStringContainsString('monthly AI budget', $stream);
        $this->assertSame([], $this->client->requests);
    }

    public function test_a_branch_limited_user_gets_no_sql_and_only_their_branch(): void
    {
        $branch = $this->row('tbl_branch', ['name' => 'AI Test Branch']);
        $user = User::query()->where('role', 1)->where('branch', 0)->firstOrFail()->replicate();
        $user->forceFill(['username' => 'ai-branch-user', 'useremail' => 'ai-branch@example.com', 'branch' => $branch, 'password' => bcrypt('x')])->save();
        $this->actingAs($user);

        $context = new ToolContext(1, (int) $user->userid);
        $this->assertSame(['business_summary', 'run_report', 'create_report', 'search_app_guide'], array_keys(ToolRegistry::for($context)));
        $this->assertSame($branch, $context->branch(null));
        $this->assertSame($branch, $context->branch(99999));
    }

    public function test_reports_print_and_download_for_their_owner_only(): void
    {
        $report = AiReports::create((int) $this->admin->userid, null, 'Top customers', '2026', 'A note.', [
            ['heading' => 'Customers', 'columns' => ['party_name', 'sales'], 'rows' => [['عميل', 1200.5], ['Ali', 300]]],
        ]);

        $this->get('/ai/reports/'.$report['uuid'])->assertOk()->assertSee('Top customers')->assertSee('عميل')->assertSee('1,500.50');
        $csv = $this->get('/ai/reports/'.$report['uuid'].'/csv')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('party_name,sales', $csv);
        $this->assertStringStartsWith('PK', $this->get('/ai/reports/'.$report['uuid'].'/xlsx')->assertOk()->streamedContent());

        // another (non-admin) user may not open it
        DB::table('tbl_ai_report')->where('uuid', $report['uuid'])->update(['userid' => 999999]);
        $other = $this->admin->replicate();
        $other->forceFill(['username' => 'ai-other', 'useremail' => 'ai-other@example.com', 'role' => 2, 'password' => bcrypt('x')])->save();
        $this->actingAs($other)->get('/ai/reports/'.$report['uuid'])->assertStatus(403); // no page.aiassistant either

        Storage::disk('local')->delete('ai/reports/'.$report['uuid'].'.json');
    }

    public function test_settings_save_reads_an_uploaded_policy_file(): void
    {
        $file = UploadedFile::fake()->createWithContent('policy.txt', "Rule 1: never share ID numbers.\n\n\n\nRule 2: answer in English.");

        $this->assertNull(AiSettings::saveUploaded(['ai_enabled' => 1, 'ai_model' => 'claude-sonnet-5-5', 'ai_effort' => 'medium', 'ai_monthly_budget' => 25, 'ai_hide_personal' => 1], $file));
        $this->assertSame("Rule 1: never share ID numbers.\n\nRule 2: answer in English.", AiSettings::policyText());
        $this->assertSame('claude-sonnet-5-5', AiSettings::model());
        $this->assertSame(25.0, AiSettings::monthlyBudget());
        $this->assertNotNull(AiSettings::policyFile());

        $bad = UploadedFile::fake()->createWithContent('policy.exe', 'x');
        $this->assertNotNull(AiSettings::saveUploaded([], $bad));

        AiSettings::removePolicy();
        $this->assertSame('', AiSettings::policyText());
    }

    public function test_floating_button_shows_on_pages_but_not_on_the_assistant_or_when_switched_off(): void
    {
        $this->get('/dailyreport')->assertOk()->assertSee('id="ejai-launcher"', false)->assertSee('data-lazy="1"', false);
        $this->get('/admin/general-settings')->assertOk()->assertSee('id="ejai-launcher"', false);
        $this->get('/aiassistant')->assertOk()->assertDontSee('id="ejai-launcher"', false);

        DB::table('tbl_config')->where('id', 1)->update(['ai_enabled' => 0]);
        app(SiteConfig::class)->refresh();
        $this->get('/dailyreport')->assertOk()->assertDontSee('id="ejai-launcher"', false);
    }

    public function test_usage_meter_prices_fallback_iterations_at_their_own_model(): void
    {
        $parts = UsageMeter::parts([
            'input_tokens' => 0, 'output_tokens' => 0,
            'iterations' => [
                ['type' => 'message', 'input_tokens' => 1000, 'output_tokens' => 10, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0],
                ['type' => 'fallback_message', 'model' => 'claude-opus-4-8', 'input_tokens' => 1000, 'output_tokens' => 100, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 2000, 'cache_creation' => ['ephemeral_1h_input_tokens' => 2000, 'ephemeral_5m_input_tokens' => 0]],
            ],
        ], 'claude-opus-5-5');

        $this->assertSame('claude-opus-5-5', $parts[0]['model']);
        $this->assertSame('claude-opus-4-8', $parts[1]['model']);
        $this->assertEqualsWithDelta((1000 * 5 + 100 * 25 + 2000 * 10) / 1e6, UsageMeter::cost($parts[1]), 1e-9);
        // an unknown model is priced at the most expensive row
        $this->assertSame(50.0, UsageMeter::price('claude-future-9')['output']);
    }

    /** One scripted model response in wire shape. */
    private static function response(array $content, string $stop, int $in, int $out, int $cacheRead, int $cacheWrite): array
    {
        return [
            'content' => $content,
            'stop_reason' => $stop,
            'usage' => ['input_tokens' => $in, 'output_tokens' => $out, 'cache_read_input_tokens' => $cacheRead, 'cache_creation_input_tokens' => $cacheWrite, 'cache_creation' => ['ephemeral_5m_input_tokens' => $cacheWrite, 'ephemeral_1h_input_tokens' => 0]],
            'model' => 'claude-opus-5-5',
            'stop_details' => null,
        ];
    }
}

/** Replays scripted responses and records every request. */
class ScriptedAiClient implements AiClient
{
    /** @var array<int, array<string, mixed>> */
    public array $script = [];

    /** @var array<int, array<string, mixed>> */
    public array $requests = [];

    public function send(array $params, callable $onText): array
    {
        $this->requests[] = $params;
        $response = array_shift($this->script) ?? throw new RuntimeException('No scripted response left.');
        foreach ($response['content'] as $block) {
            if ($block['type'] === 'text') {
                $onText($block['text']);
            }
        }

        return $response;
    }
}
