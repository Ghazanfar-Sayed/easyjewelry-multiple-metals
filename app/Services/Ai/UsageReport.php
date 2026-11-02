<?php

namespace App\Services\Ai;

use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;

/**
 * The AI Usage page of both UIs: what the assistant cost in a period, per day, per user, per model,
 * the cache hit rate (the share of the prompt read from the cache at a fraction of the price) and
 * the most expensive questions. Users without "AI costs of all users" only see their own.
 */
class UsageReport
{
    public static function seesAll(): bool
    {
        return Legacy::role() === 1 || LegacyAccess::can(Permissions::AI_USAGE_ALL);
    }

    /** @return array<string, mixed> */
    public static function build(string $from, string $to, ?int $userId = null): array
    {
        if (! self::seesAll()) {
            $userId = Legacy::userId();
        }

        $base = fn () => DB::table('tbl_ai_usage as u')
            ->whereBetween('u.created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($userId !== null, fn ($q) => $q->where('u.userid', $userId));

        $t = $base()->selectRaw('count(*) as calls, coalesce(sum(cost_usd),0) as cost, coalesce(sum(input_tokens),0) as input, coalesce(sum(output_tokens),0) as output,
                coalesce(sum(cache_read_tokens),0) as cache_read, coalesce(sum(cache_write_tokens),0) as cache_write,
                count(distinct concat(coalesce(conversation_id,0), "|", coalesce(question,""))) as questions')->first();

        $prompt = (int) $t->input + (int) $t->cache_read + (int) $t->cache_write;

        $users = DB::table('tbl_user')->pluck('username', 'userid');

        return [
            'from' => $from,
            'to' => $to,
            'user' => $userId,
            'totals' => [
                'cost' => round((float) $t->cost, 4),
                'calls' => (int) $t->calls,
                'questions' => (int) $t->questions,
                'per_question' => (int) $t->questions > 0 ? round((float) $t->cost / (int) $t->questions, 4) : 0,
                'input' => (int) $t->input,
                'output' => (int) $t->output,
                'cache_read' => (int) $t->cache_read,
                'cache_write' => (int) $t->cache_write,
                'cache_hit' => $prompt > 0 ? round(100 * (int) $t->cache_read / $prompt, 1) : 0,
            ],
            'days' => $base()->selectRaw('date(u.created_at) as day, count(*) as calls, sum(cost_usd) as cost')
                ->groupByRaw('date(u.created_at)')->orderBy('day')->get()
                ->map(fn ($r) => ['day' => $r->day, 'calls' => (int) $r->calls, 'cost' => round((float) $r->cost, 4)])->all(),
            'users' => $base()->selectRaw('u.userid, count(*) as calls, sum(cost_usd) as cost')
                ->groupBy('u.userid')->orderByDesc('cost')->get()
                ->map(fn ($r) => ['user' => $users[$r->userid] ?? ('#'.$r->userid), 'calls' => (int) $r->calls, 'cost' => round((float) $r->cost, 4)])->all(),
            'models' => $base()->selectRaw('u.model, count(*) as calls, sum(cost_usd) as cost, sum(cache_read_tokens) as cache_read, sum(input_tokens + cache_read_tokens + cache_write_tokens) as prompt')
                ->groupBy('u.model')->orderByDesc('cost')->get()
                ->map(fn ($r) => ['model' => (string) (config('ai.models.'.$r->model.'.label') ?? $r->model), 'calls' => (int) $r->calls, 'cost' => round((float) $r->cost, 4), 'cache_hit' => (int) $r->prompt > 0 ? round(100 * (int) $r->cache_read / (int) $r->prompt, 1) : 0])->all(),
            'top' => $base()->selectRaw('u.userid, u.conversation_id, u.question, count(*) as calls, sum(cost_usd) as cost, max(u.created_at) as at')
                ->whereNotNull('u.question')->groupBy('u.userid', 'u.conversation_id', 'u.question')->orderByDesc('cost')->limit(10)->get()
                ->map(fn ($r) => ['user' => $users[$r->userid] ?? ('#'.$r->userid), 'question' => (string) $r->question, 'calls' => (int) $r->calls, 'cost' => round((float) $r->cost, 4), 'at' => (string) $r->at])->all(),
            'budget' => UsageMeter::status(Legacy::userId()),
            'user_options' => self::seesAll() ? DB::table('tbl_ai_usage')->distinct()->pluck('userid')->mapWithKeys(fn ($id) => [$id => $users[$id] ?? ('#'.$id)])->all() : [],
        ];
    }
}
