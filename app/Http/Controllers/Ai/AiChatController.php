<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Services\Ai\AgentService;
use App\Services\Ai\AiAudit;
use App\Services\Ai\AiCommands;
use App\Services\Ai\AiDrafts;
use App\Services\Ai\AiFiles;
use App\Services\Ai\AiReminders;
use App\Services\Ai\AiSettings;
use App\Services\Ai\KnowledgeGraph;
use App\Services\Ai\ResultStore;
use App\Services\Ai\UsageMeter;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AI Assistant endpoints shared by the classic /aiassistant page and the Filament AI Assistant page
 * (public/assets/js/ai-chat.js). A user only ever sees their own conversations. POST /ai/chat
 * answers as server-sent events so the reply shows while it is written — no queue needed, which
 * keeps it working on shared hosting.
 */
class AiChatController extends Controller
{
    public static function allowed(): bool
    {
        return LegacyAccess::allows('aiassistant');
    }

    private function guard(): void
    {
        abort_unless(self::allowed(), 403);
    }

    public function conversations(): JsonResponse
    {
        $this->guard();

        return response()->json([
            'conversations' => DB::table('tbl_ai_conversation')->where('userid', Legacy::userId())->whereNull('deleted_at')
                ->orderByDesc('updated_at')->limit(100)
                ->get(['id', 'title', 'turns', 'total_cost', 'updated_at']),
            'budget' => UsageMeter::status(Legacy::userId()),
            'ready' => AiSettings::ready(),
            'turns_warning' => (int) config('ai.limits.turns_warning'),
        ]);
    }

    /** The turns of one conversation for the chat: question, answer text, report cards, cost. */
    public function show(int $id): JsonResponse
    {
        $this->guard();
        $conversation = $this->own($id);

        $messages = DB::table('tbl_ai_message')->where('conversation_id', $id)->orderBy('id')->get(['role', 'display_text', 'content', 'created_at']);
        $turns = [];
        foreach ($messages as $message) {
            if ($message->role === 'user' && $message->display_text !== null) {
                // the files sent with the question, as links (a pruned file is no longer offered)
                $files = [];
                foreach ((array) json_decode($message->content, true) as $block) {
                    if (($block['type'] ?? '') === 'ej_file' && ($file = AiFiles::row((string) $block['uuid'])) !== null) {
                        $files[] = $file->purged_at === null ? AiFiles::card($file) : ['name' => $file->name, 'url' => ''];
                    }
                }
                $turns[] = ['question' => $message->display_text, 'files' => $files, 'answer' => '', 'from' => $message->created_at];
            } elseif ($message->role === 'assistant' && $message->display_text !== null && $turns !== []) {
                $turns[count($turns) - 1]['answer'] = trim($turns[count($turns) - 1]['answer']."\n\n".$message->display_text);
            }
        }

        $reports = DB::table('tbl_ai_report')->where('conversation_id', $id)->where('expires_at', '>', now())->orderBy('id')->get(['uuid', 'title', 'row_count', 'created_at']);
        $usage = DB::table('tbl_ai_usage')->where('conversation_id', $id)->orderBy('id')->get(['cost_usd', 'created_at']);
        $drafts = DB::table('tbl_ai_draft')->where('conversation_id', $id)->orderBy('id')->get(['uuid', 'created_at']);
        $reminders = collect(AiReminders::inConversation($id));
        foreach ($turns as $i => &$turn) {
            $until = $turns[$i + 1]['from'] ?? '9999-12-31';
            $turn['reports'] = $reports->filter(fn ($r) => $r->created_at >= $turn['from'] && $r->created_at < $until)
                ->map(fn ($r) => ['uuid' => $r->uuid, 'title' => $r->title, 'rows' => (int) $r->row_count])->values();
            // each draft with its state now (pending / opened / saved as … / discarded / expired)
            $turn['drafts'] = $drafts->filter(fn ($d) => $d->created_at >= $turn['from'] && $d->created_at < $until)
                ->map(fn ($d) => AiDrafts::card($d->uuid))->values();
            // each reminder the assistant added, as it stands now (set / changed / undone / deleted)
            $turn['reminders'] = $reminders->filter(fn ($r) => $r['created_at'] >= $turn['from'] && $r['created_at'] < $until)
                ->map(fn ($r) => AiReminders::card($r['id']))->values();
            $turn['cost'] = round((float) $usage->filter(fn ($u) => $u->created_at >= $turn['from'] && $u->created_at < $until)->sum('cost_usd'), 6);
            unset($turn['from']);
        }
        unset($turn);

        return response()->json(['conversation' => $conversation, 'turns' => $turns]);
    }

    public function rename(Request $request, int $id): JsonResponse
    {
        $this->guard();
        $this->own($id);
        $title = trim((string) $request->input('title'));
        if ($title !== '') {
            DB::table('tbl_ai_conversation')->where('id', $id)->update(['title' => mb_substr($title, 0, 200)]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Hides the chat from its user. The transcript stays for the audit trail (AI Audit Log); only the
     * working files of its results are removed.
     */
    public function destroy(int $id): JsonResponse
    {
        $this->guard();
        $conversation = $this->own($id);

        DB::table('tbl_ai_conversation')->where('id', $id)->update(['deleted_at' => now()]);
        (new ResultStore($id))->forgetAll();
        AiAudit::log('conversation.deleted', $conversation->title, null, 'ok', $id);

        return response()->json(['ok' => true]);
    }

    /** "Undo" on a reminder card: removes the reminder the assistant added, if nobody changed it since. */
    public function undoReminder(int $id): JsonResponse
    {
        $this->guard();
        $card = AiReminders::undo($id);
        abort_if($card === null, 404);

        return response()->json(['reminder' => $card]);
    }

    /** The paperclip: a PDF or photo picked for the next question (a supplier's invoice to read). */
    public function upload(Request $request): JsonResponse
    {
        $this->guard();
        $upload = $request->file('file');
        if ($upload === null || ! $upload->isValid()) {
            return response()->json(['error' => 'The file did not arrive. It may be larger than the server accepts; try a smaller photo.'], 422);
        }

        try {
            return response()->json(['file' => AiFiles::store($upload)]);
        } catch (RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /** An attached file, shown in the browser (its owner, or whoever may read the AI audit trail). */
    public function file(string $uuid)
    {
        $this->guard();
        $file = AiFiles::row($uuid);
        abort_if($file === null || $file->purged_at !== null || ! AiFiles::mayView($file), 404);
        if ((int) $file->userid !== Legacy::userId()) {
            AiAudit::log('file.opened', $file->name, ['uuid' => $file->uuid], 'ok', $file->conversation_id);
        }

        return Storage::disk('local')->response($file->path, $file->name, ['Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff'], 'inline');
    }

    /** "Discard" on a draft card: the draft can no longer be opened (recorded in the audit trail). */
    public function discardDraft(string $uuid): JsonResponse
    {
        $this->guard();
        abort_unless(AiDrafts::discard($uuid), 404);

        return response()->json(['draft' => AiDrafts::card($uuid)]);
    }

    /** The "/" commands of the chat (built-in + the company's own). */
    public function commands(): JsonResponse
    {
        $this->guard();

        return response()->json(['commands' => AiCommands::forChat()]);
    }

    /**
     * "/go <page>": the pages of the UI the user is in that match, best first. No model call, no cost.
     * The chosen one is recorded when the browser opens it (?pick=url).
     */
    public function go(Request $request): JsonResponse
    {
        $this->guard();
        $ui = $request->query('ui') === 'filament' ? 'filament' : 'classic';
        $query = mb_substr(trim((string) $request->query('q')), 0, 100);

        if ($request->filled('pick')) {
            AiAudit::log('navigate', mb_substr((string) $request->query('pick'), 0, 120), ['query' => $query, 'ui' => $ui]);

            return response()->json(['ok' => true]);
        }

        // classic addresses are routes ("/createinvoice"), panel ones already carry any sub-folder
        $pages = array_map(function (array $page) use ($ui, $request) {
            if ($page['url'] !== '') {
                $page['url'] = $ui === 'classic' ? url($page['url']) : $request->getSchemeAndHttpHost().$page['url'];
            }

            return $page;
        }, KnowledgeGraph::findPages($query, $ui, 8));
        // open straight away when one page clearly wins
        $direct = $pages !== [] && (count($pages) === 1 || $pages[0]['score'] >= ($pages[1]['score'] ?? 0) + 10);

        return response()->json(['pages' => $pages, 'direct' => $direct]);
    }

    public function chat(Request $request, AgentService $agent): StreamedResponse|JsonResponse
    {
        $this->guard();

        $message = trim((string) $request->input('message'));
        $fileIds = array_values((array) $request->input('files', []));
        if ($message === '' && $fileIds !== []) {
            $message = 'Read the attached file. If it is a supplier\'s invoice, prepare a purchase bill from it.';
        }
        if ($message === '' || mb_strlen($message) > 4000) {
            return response()->json(['error' => 'Write a question of up to 4000 characters.'], 422);
        }
        if (! AiSettings::ready()) {
            return response()->json(['error' => AiSettings::enabled()
                ? 'The AI Assistant has no API key yet (ANTHROPIC_API_KEY in .env).'
                : 'The AI Assistant is switched off. An admin can switch it on in Settings > General.'], 422);
        }

        $id = (int) $request->input('conversation_id');
        if ($id > 0) {
            $this->own($id);
        }
        $files = AiFiles::forQuestion($fileIds, max(0, $id));
        if (count($files) < count($fileIds)) {
            return response()->json(['error' => 'An attached file is no longer available (or more than '.config('ai.limits.files_per_question').' were attached). Attach it again.'], 422);
        }
        if ($id <= 0) {
            $id = (int) DB::table('tbl_ai_conversation')->insertGetId([
                'userid' => Legacy::userId(),
                'title' => 'New chat',
                'branch' => Legacy::branch(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        AiFiles::bind($files, $id);

        return response()->stream(function () use ($agent, $id, $message, $files) {
            if ((int) ini_get('max_execution_time') !== 0) {
                @set_time_limit(300); // more time for a long answer, but never a limit where there was none
            }
            ignore_user_abort(true); // finish and save the answer even if the tab is closed
            // PHP's own output buffer would hold the events back; tests capture the stream in one
            $live = ! app()->runningUnitTests();
            while ($live && ob_get_level() > 0) {
                ob_end_flush();
            }

            $send = function (string $event, array $data) use ($live): void {
                echo 'event: '.$event."\n".'data: '.json_encode($data, JSON_UNESCAPED_UNICODE)."\n\n";
                if ($live) {
                    flush();
                }
            };

            $send('conversation', ['id' => $id]);
            $agent->ask($id, $message, $send, $files);
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=UTF-8',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no', // nginx / LiteSpeed: do not buffer the stream
        ]);
    }

    private function own(int $id): object
    {
        $conversation = DB::table('tbl_ai_conversation')->where('id', $id)->where('userid', Legacy::userId())->whereNull('deleted_at')->first();
        abort_if($conversation === null, 404);

        return $conversation;
    }
}
