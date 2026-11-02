<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;

/**
 * Prices every model call from its `usage` (config('ai.models'), USD per million tokens), logs it
 * to tbl_ai_usage, and checks the three caps of Settings > General before the next call: the
 * company's month, the user's month, and the question being answered.
 */
class UsageMeter
{
    /**
     * Normalised token counts of one response. With a server-side fallback the response carries
     * one usage "iteration" per model that ran; each is priced at its own model.
     *
     * @param  array<string, mixed>  $usage  the response usage in wire shape (snake_case)
     * @return array<int, array{model: string, input: int, output: int, cache_read: int, cache_write_5m: int, cache_write_1h: int}>
     */
    public static function parts(array $usage, string $model): array
    {
        $parts = [];
        $iterations = array_values(array_filter((array) ($usage['iterations'] ?? []), 'is_array'));

        foreach ($iterations !== [] ? $iterations : [$usage] as $item) {
            $creation = (array) ($item['cache_creation'] ?? []);
            $write = (int) ($item['cache_creation_input_tokens'] ?? 0);
            $write1h = (int) ($creation['ephemeral_1h_input_tokens'] ?? 0);
            $write5m = array_key_exists('ephemeral_5m_input_tokens', $creation) ? (int) $creation['ephemeral_5m_input_tokens'] : max(0, $write - $write1h);

            $parts[] = [
                'model' => (string) ($item['model'] ?? $model),
                'input' => (int) ($item['input_tokens'] ?? 0),
                'output' => (int) ($item['output_tokens'] ?? 0),
                'cache_read' => (int) ($item['cache_read_input_tokens'] ?? 0),
                'cache_write_5m' => $write5m,
                'cache_write_1h' => $write1h,
            ];
        }

        return $parts;
    }

    /** @param  array{model: string, input: int, output: int, cache_read: int, cache_write_5m: int, cache_write_1h: int}  $part */
    public static function cost(array $part): float
    {
        $price = self::price($part['model']);

        return ($part['input'] * $price['input']
            + $part['output'] * $price['output']
            + $part['cache_read'] * $price['cache_read']
            + $part['cache_write_5m'] * $price['cache_write_5m']
            + $part['cache_write_1h'] * $price['cache_write_1h']) / 1_000_000;
    }

    /** @return array{input: float, output: float, cache_read: float, cache_write_5m: float, cache_write_1h: float} */
    public static function price(string $model): array
    {
        $models = (array) config('ai.models');
        if (isset($models[$model])) {
            return $models[$model];
        }
        // a dated / unknown id: the closest known prefix, else the most expensive row
        foreach ($models as $id => $row) {
            if (str_starts_with($model, $id)) {
                return $row;
            }
        }
        usort($models, fn ($a, $b) => $b['output'] <=> $a['output']);

        return $models[0];
    }

    /**
     * Log one model call. Returns its cost.
     *
     * @param  array<string, mixed>  $usage
     */
    public static function record(int $userId, ?int $conversationId, string $model, array $usage, int $toolCalls, ?string $question): float
    {
        $total = 0.0;
        foreach (self::parts($usage, $model) as $part) {
            $cost = self::cost($part);
            $total += $cost;

            DB::table('tbl_ai_usage')->insert([
                'userid' => $userId,
                'conversation_id' => $conversationId,
                'model' => mb_substr($part['model'], 0, 64),
                'input_tokens' => $part['input'],
                'output_tokens' => $part['output'],
                'cache_read_tokens' => $part['cache_read'],
                'cache_write_tokens' => $part['cache_write_5m'] + $part['cache_write_1h'],
                'cost_usd' => round($cost, 6),
                'tool_calls' => $toolCalls,
                'question' => $question !== null ? mb_substr($question, 0, 255) : null,
                'created_at' => now(),
            ]);
        }

        if ($conversationId !== null) {
            DB::table('tbl_ai_conversation')->where('id', $conversationId)->increment('total_cost', round($total, 6));
        }

        return $total;
    }

    public static function monthSpend(?int $userId = null): float
    {
        return (float) DB::table('tbl_ai_usage')
            ->where('created_at', '>=', now()->startOfMonth())
            ->when($userId !== null, fn ($q) => $q->where('userid', $userId))
            ->sum('cost_usd');
    }

    /**
     * Why the next model call may not be made, or null when it may. $spentThisTurn is what the
     * question has cost so far.
     */
    public static function blockedReason(int $userId, float $spentThisTurn = 0.0): ?string
    {
        $company = AiSettings::monthlyBudget();
        if ($company > 0 && self::monthSpend() >= $company) {
            return 'The company\'s monthly AI budget of $'.number_format($company, 2).' has been used up. An admin can raise it in Settings > General.';
        }

        $user = AiSettings::userMonthlyBudget();
        if ($user > 0 && self::monthSpend($userId) >= $user) {
            return 'Your monthly AI budget of $'.number_format($user, 2).' has been used up. An admin can raise it in Settings > General.';
        }

        $turn = AiSettings::turnBudget();
        if ($turn > 0 && $spentThisTurn >= $turn) {
            return 'This question reached the limit of $'.number_format($turn, 2).' per question, so the assistant stopped here. Ask a narrower question, or an admin can raise the limit.';
        }

        return null;
    }

    /**
     * The figures of the budget bar on the chat page.
     *
     * @return array{user_month: float, user_cap: float, company_month: float, company_cap: float, warn: bool}
     */
    public static function status(int $userId): array
    {
        $userMonth = self::monthSpend($userId);
        $companyMonth = self::monthSpend();
        $userCap = AiSettings::userMonthlyBudget();
        $companyCap = AiSettings::monthlyBudget();

        return [
            'user_month' => round($userMonth, 4),
            'user_cap' => $userCap,
            'company_month' => round($companyMonth, 4),
            'company_cap' => $companyCap,
            'warn' => ($userCap > 0 && $userMonth >= 0.8 * $userCap) || ($companyCap > 0 && $companyMonth >= 0.8 * $companyCap),
        ];
    }
}
