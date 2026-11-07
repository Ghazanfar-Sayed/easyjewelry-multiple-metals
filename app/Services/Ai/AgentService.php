<?php

namespace App\Services\Ai;

use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Services\Ai\Tools\Tool;
use App\Services\Ai\Tools\ToolContext;
use App\Support\Legacy;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * The agent loop of one question: send the conversation, run the tools the model asks for, send
 * their results back, until the model answers (at most config('ai.limits.max_rounds') calls).
 * Every call is priced and logged before the next one, and the caps are checked before each call.
 * The history is append-only: assistant turns are stored exactly as received (thinking blocks
 * included) and replayed unchanged, which keeps the prompt cache valid turn after turn.
 *
 * $emit receives the events the chat streams to the browser:
 *   status {text}  ·  delta {text}  ·  retract {text} (take back text written before a tool call)
 *   report {uuid, title, rows}  ·  draft {…}  ·  reminder {…}  ·  usage {cost, turn_cost}  ·  error {text}  ·  done {...}
 */
class AgentService
{
    public const BETAS = ['server-side-fallback-2026-07-01', 'context-management-2025-06-27'];

    /** Tools whose results are the software's own text (guide, structure, arithmetic), not company data: not screened. */
    private const OWN_TEXT_TOOLS = ['search_app_guide', 'describe_tables', 'calculate'];

    public function __construct(private AiClient $client) {}

    /**
     * @param  callable(string, array<string, mixed>): void  $emit
     * @param  array<int, object>  $files  tbl_ai_file rows sent with the question (AiFiles::forQuestion)
     */
    public function ask(int $conversationId, string $question, callable $emit, array $files = []): void
    {
        $userId = Legacy::userId();
        $context = new ToolContext($conversationId, $userId);
        $tools = ToolRegistry::all();
        $history = $this->history($conversationId);

        // a question interrupted while its tools ran left tool calls without results; the API
        // refuses that, so their results are appended (never edited in) as "interrupted"
        $last = end($history);
        if ($last !== false && $last['role'] === 'assistant') {
            $pending = array_filter((array) $last['content'], fn ($b) => ($b['type'] ?? '') === 'tool_use');
            if ($pending !== []) {
                $repair = ['role' => 'user', 'content' => array_values(array_map(fn ($b) => ['type' => 'tool_result', 'tool_use_id' => $b['id'], 'content' => 'Interrupted: the user asked a new question.', 'is_error' => true], $pending))];
                $history[] = $repair;
                $this->store($conversationId, $repair, null);
            }
        }

        // attached files go first (the model reads images / documents best before the question); the
        // stored message keeps a reference to each, the request carries the file itself
        $attached = array_map(fn ($f) => ['type' => 'ej_file', 'uuid' => $f->uuid], $files);
        $list = implode("\n", array_map(fn ($f, $i) => ($i + 1).'. '.$f->name.' (file id '.$f->uuid.')', $files, array_keys($files)));
        // a question (or an attached PDF's text) that tries to steer the assistant gets a line from the
        // system saying so, and goes into the audit trail (SecurityScreen)
        $warnings = array_filter([
            SecurityScreen::check($question, 'question', $conversationId),
            ...array_map(fn ($f) => SecurityScreen::check(AiFiles::text($f), 'file '.$f->name, $conversationId), $files),
        ]);
        $userMessage = ['role' => 'user', 'content' => [...$attached, ['type' => 'text', 'text' => PromptBuilder::context()
            .($warnings !== [] ? "\n".implode("\n", $warnings) : '')
            ."\n\n".$question.($files !== [] ? "\n\n[Attached files]\n".$list : '')]]];
        $history[] = $this->expand($userMessage);
        $this->store($conversationId, $userMessage, $question);
        $this->touch($conversationId, $question);
        AiAudit::log('question', null, ['text' => $question, 'files' => array_map(fn ($f) => $f->name.' ('.$f->uuid.')', $files) ?: null], 'ok', $conversationId);

        $request = [
            'model' => AiSettings::model(),
            'maxTokens' => (int) config('ai.limits.max_tokens'),
            'system' => PromptBuilder::system(),
            'tools' => PromptBuilder::tools(array_values($tools)),
            'thinking' => ['type' => 'adaptive'],
            'outputConfig' => ['effort' => AiSettings::effort()],
            // moves the conversation's cache breakpoint forward every turn (5-minute cache)
            'cacheControl' => ['type' => 'ephemeral'],
            // old tool results are dropped from long chats instead of being paid for again and again
            'contextManagement' => ['edits' => [[
                'type' => 'clear_tool_uses_20250919',
                'trigger' => ['type' => 'input_tokens', 'value' => (int) config('ai.limits.clear_tool_results_at')],
                'keep' => ['type' => 'tool_uses', 'value' => 3],
            ]]],
            // a policy refusal is retried on the model the API picks for that kind of refusal
            'fallbacks' => 'default',
            'betas' => self::BETAS,
        ];

        $spent = 0.0;
        $answered = false;
        $wrote = false;
        $paragraph = false;
        $rounds = (int) config('ai.limits.max_rounds');

        for ($round = 1; $round <= $rounds; $round++) {
            if (($reason = UsageMeter::blockedReason($userId, $spent)) !== null) {
                $emit('error', ['text' => $reason]);
                AiAudit::log('blocked', null, ['reason' => $reason, 'spent_this_question' => round($spent, 6)], 'blocked', $conversationId);

                break;
            }

            try {
                // text of a later round starts a new paragraph (the saved chat joins them the same way)
                $roundText = '';
                $response = $this->client->send([...$request, 'messages' => $history], function (string $text) use ($emit, &$paragraph, &$roundText) {
                    if ($paragraph) {
                        $emit('delta', ['text' => "\n\n"]);
                        $roundText .= "\n\n";
                        $paragraph = false;
                    }
                    $emit('delta', ['text' => $text]);
                    $roundText .= $text;
                });
                // text written on the way to a tool call is the model's working note, not the answer:
                // the chat takes it back (the status lines already say what is being done)
                if ($roundText !== '' && ($response['stop_reason'] ?? '') === 'tool_use') {
                    $emit('retract', ['text' => $roundText]);
                } elseif ($roundText !== '') {
                    $wrote = true;
                }
                $paragraph = $wrote;
            } catch (Throwable $e) {
                report($e);
                // a 4xx is a refusal of the request (key, workspace, settings), not an outage; admins see why
                $refused = $e instanceof APIStatusException && ($e->status ?? 500) < 500 && ! $e instanceof RateLimitException;
                $why = $e instanceof APIStatusException ? (string) data_get($e->body, 'error.message', '') : '';
                $emit('error', ['text' => $refused
                    ? 'The AI service refused the request'.(Legacy::role() === 1 && $why !== '' ? ': '.mb_substr($why, 0, 300) : ' — an admin can see why in the AI Audit Log.')
                    : 'The AI service could not be reached ('.class_basename($e).'). Please try again in a moment.']);
                AiAudit::log('error', $e instanceof APIStatusException ? 'AI service HTTP '.$e->status : 'AI service unreachable',
                    ['message' => mb_substr($why !== '' ? $why : $e->getMessage(), 0, 1000)], 'error', $conversationId);

                break;
            }

            $toolUses = array_values(array_filter($response['content'], fn ($b) => ($b['type'] ?? '') === 'tool_use'));
            $cost = UsageMeter::record($userId, $conversationId, $response['model'], $response['usage'], count($toolUses), $question);
            $spent += $cost;
            $emit('usage', ['cost' => round($cost, 6), 'turn_cost' => round($spent, 6)]);

            $assistant = ['role' => 'assistant', 'content' => $response['content']];
            $history[] = $assistant;
            $text = trim(implode("\n\n", array_map(fn ($b) => (string) $b['text'], array_filter($response['content'], fn ($b) => ($b['type'] ?? '') === 'text'))));
            $stop = $response['stop_reason'];
            // only the answer is shown again when the chat is reopened (not a note before a tool call)
            $this->store($conversationId, $assistant, $text !== '' && $stop !== 'tool_use' ? $text : null);
            if ($text !== '' && $stop !== 'tool_use') {
                AiAudit::log('answer', $response['model'], ['text' => $text, 'cost_this_question' => round($spent, 6)], 'ok', $conversationId);
            }
            if ($stop === 'refusal') {
                $emit('error', ['text' => 'The assistant declined this request'.(isset($response['stop_details']['explanation']) ? ': '.$response['stop_details']['explanation'] : '.')]);
                AiAudit::log('refusal', (string) ($response['stop_details']['category'] ?? ''), $response['stop_details'] ?? null, 'refused', $conversationId);
                $answered = true;

                break;
            }
            if ($stop === 'max_tokens') {
                $emit('error', ['text' => 'The answer was cut off because it was too long. Ask for a report instead, or a narrower question.']);
                $answered = true;

                break;
            }
            if ($stop !== 'tool_use' || $toolUses === []) {
                $answered = $stop !== 'pause_turn';
                if ($answered) {
                    break;
                }

                continue;
            }

            $results = [];
            foreach ($toolUses as $use) {
                $results[] = $this->runTool($tools[$use['name']] ?? null, $use, $context, $emit);
            }
            foreach ($context->reports as $report) {
                $emit('report', $report);
            }
            foreach ($context->drafts as $draft) {
                $emit('draft', $draft);
            }
            foreach ($context->reminders as $reminder) {
                $emit('reminder', $reminder);
            }
            $context->reports = [];
            $context->drafts = [];
            $context->reminders = [];

            $toolMessage = ['role' => 'user', 'content' => $results];
            $history[] = $toolMessage;
            $this->store($conversationId, $toolMessage, null);
        }

        if (! $answered && $round > $rounds) {
            $emit('error', ['text' => 'The assistant stopped after '.$rounds.' steps without a final answer. Try a more specific question.']);
        }

        $emit('done', ['turn_cost' => round($spent, 6), 'budget' => UsageMeter::status($userId)]);
    }

    /** @param  array<string, mixed>  $use */
    private function runTool(?Tool $tool, array $use, ToolContext $context, callable $emit): array
    {
        $result = ['type' => 'tool_result', 'tool_use_id' => (string) $use['id']];
        if ($tool === null) {
            return [...$result, 'content' => 'Unknown tool "'.$use['name'].'".', 'is_error' => true];
        }

        $input = is_array($use['input'] ?? null) ? $use['input'] : [];
        $emit('status', ['text' => $tool->status($input)]);
        $started = microtime(true);

        try {
            // data tools are read-only (no write reaches the database, their transaction is rolled back);
            // the report / draft tools may write the assistant's own tbl_ai_* tables and nothing else
            $output = ReadOnlyGuard::run(fn () => $tool->run($input, $context), ownTablesOnly: ! $tool->readOnly(), insertInto: $tool->insertsInto());
            // company data (party names, memos, descriptions) may carry planted instructions
            if (! in_array($tool->name(), self::OWN_TEXT_TOOLS, true) && ($warning = SecurityScreen::check($output, 'tool '.$tool->name(), $context->conversationId)) !== '') {
                $output .= "\n\n".$warning;
            }
            $this->auditTool($tool, $input, $output, 'ok', $context, $started);

            return [...$result, 'content' => $output];
        } catch (RuntimeException $e) {
            $this->auditTool($tool, $input, $e->getMessage(), str_starts_with($e->getMessage(), 'Refused') || str_contains($e->getMessage(), 'may not') ? 'refused' : 'error', $context, $started);

            return [...$result, 'content' => $e->getMessage(), 'is_error' => true];
        } catch (Throwable $e) {
            report($e);
            $message = 'The tool failed ('.mb_substr($e->getMessage(), 0, 200).'). Try another way.';
            $this->auditTool($tool, $input, $message, 'error', $context, $started);

            return [...$result, 'content' => $message, 'is_error' => true];
        }
    }

    /** Every tool call in the audit trail: what was asked, what came back (as the model saw it), how long it took. */
    private function auditTool(Tool $tool, array $input, string $output, string $outcome, ToolContext $context, float $started): void
    {
        AiAudit::log('tool', $tool->name(), [
            'input' => $input,
            'output' => mb_substr($output, 0, 4000),
        ], $outcome, $context->conversationId, (int) round(1000 * (microtime(true) - $started)));
    }

    /** @return array<int, array{role: string, content: mixed}> */
    private function history(int $conversationId): array
    {
        return DB::table('tbl_ai_message')->where('conversation_id', $conversationId)->orderBy('id')->get()
            ->map(fn ($m) => $this->expand(['role' => $m->role, 'content' => json_decode($m->content, true)]))
            ->all();
    }

    /** A stored message as the API takes it: each file reference becomes the image / PDF it points to. */
    private function expand(array $message): array
    {
        if ($message['role'] !== 'user' || ! is_array($message['content'])) {
            return $message;
        }
        $message['content'] = array_map(fn ($b) => ($b['type'] ?? '') === 'ej_file' ? AiFiles::block((string) $b['uuid']) : $b, $message['content']);

        return $message;
    }

    private function store(int $conversationId, array $message, ?string $display): void
    {
        DB::table('tbl_ai_message')->insert([
            'conversation_id' => $conversationId,
            'role' => $message['role'],
            'content' => json_encode($message['content'], JSON_UNESCAPED_UNICODE),
            'display_text' => $display,
            'created_at' => now(),
        ]);
    }

    private function touch(int $conversationId, string $question): void
    {
        $conversation = DB::table('tbl_ai_conversation')->where('id', $conversationId)->first();
        DB::table('tbl_ai_conversation')->where('id', $conversationId)->update([
            'turns' => (int) $conversation->turns + 1,
            'title' => (int) $conversation->turns === 0 ? mb_substr(trim(preg_replace('/\s+/', ' ', $question) ?? $question), 0, 80) : $conversation->title,
            'updated_at' => now(),
        ]);
    }
}
