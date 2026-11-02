<?php

namespace App\Services\Ai;

use App\Services\SiteConfig;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Settings > General "AI Assistant" (tbl_config.ai_*), read and saved the same way by the classic
 * GeneralsetController and the Filament GeneralSettings page. The API key is never stored here:
 * it is ANTHROPIC_API_KEY in .env (config('ai.api_key')).
 */
class AiSettings
{
    /** Private storage folder of the uploaded privacy & policy file (local disk, storage/app/private). */
    public const POLICY_DIR = 'ai/policy';

    public const POLICY_EXTENSIONS = ['pdf', 'txt', 'md'];

    private static function row(): object
    {
        return app(SiteConfig::class)->row();
    }

    public static function enabled(): bool
    {
        return (int) (self::row()->ai_enabled ?? 0) === 1;
    }

    public static function apiKeySet(): bool
    {
        return (string) config('ai.api_key') !== '';
    }

    /** Usable right now: switched on and a key in .env. */
    public static function ready(): bool
    {
        return self::enabled() && self::apiKeySet();
    }

    public static function model(): string
    {
        $model = (string) (self::row()->ai_model ?? '');

        return array_key_exists($model, self::modelOptions()) ? $model : (string) config('ai.default_model');
    }

    /** @return array<string, string> the models Settings offers (fallback-only rows excluded) */
    public static function modelOptions(): array
    {
        $out = [];
        foreach ((array) config('ai.models') as $id => $row) {
            if (! ($row['fallback_only'] ?? false)) {
                $out[$id] = $row['label'].' — $'.rtrim(rtrim(number_format($row['input'], 2), '0'), '.').' / $'.rtrim(rtrim(number_format($row['output'], 2), '0'), '.').' per 1M tokens';
            }
        }

        return $out;
    }

    public static function effort(): string
    {
        $effort = (string) (self::row()->ai_effort ?? 'low');

        return array_key_exists($effort, (array) config('ai.efforts')) ? $effort : 'low';
    }

    /** USD, 0 = no limit. */
    public static function monthlyBudget(): float
    {
        return max(0.0, (float) (self::row()->ai_monthly_budget ?? 0));
    }

    public static function userMonthlyBudget(): float
    {
        return max(0.0, (float) (self::row()->ai_user_monthly_budget ?? 0));
    }

    public static function turnBudget(): float
    {
        return max(0.0, (float) (self::row()->ai_turn_budget ?? 0.5));
    }

    public static function hidePersonal(): bool
    {
        return (int) (self::row()->ai_hide_personal ?? 1) === 1;
    }

    /** @return array<string> extra blocked "column" or "table.column" names from Settings */
    public static function extraBlocked(): array
    {
        $raw = (string) (self::row()->ai_blocked_columns ?? '');

        return array_values(array_filter(array_map(
            fn (string $s): string => strtolower(trim($s)),
            preg_split('/[\s,;]+/', $raw) ?: [],
        )));
    }

    public static function policyText(): string
    {
        return trim((string) (self::row()->ai_policy_text ?? ''));
    }

    public static function policyFile(): ?string
    {
        $file = (string) (self::row()->ai_policy_file ?? '');

        return $file !== '' ? $file : null;
    }

    public static function policyUpdatedAt(): ?string
    {
        return self::row()->ai_policy_updated_at ?? null;
    }

    /** Rough token count (≈ 4 characters per token) for the "your policy is long" hint. */
    public static function approxTokens(string $text): int
    {
        return (int) ceil(mb_strlen($text) / 4);
    }

    /**
     * Save the form of either UI. $policyText is what the admin left in the text box; a new upload
     * replaces both the stored file and that text (its extracted text wins, so the box shows what
     * the agent will read). Returns an error message, or null when saved.
     *
     * @param  array<string, mixed>  $input
     */
    public static function save(array $input, ?string $uploadPath = null, ?string $uploadName = null): ?string
    {
        $model = (string) ($input['ai_model'] ?? '');
        $effort = (string) ($input['ai_effort'] ?? '');
        $policy = (string) ($input['ai_policy_text'] ?? '');

        $update = [
            'ai_enabled' => ! empty($input['ai_enabled']) ? 1 : 0,
            'ai_model' => array_key_exists($model, self::modelOptions()) ? $model : (string) config('ai.default_model'),
            'ai_effort' => array_key_exists($effort, (array) config('ai.efforts')) ? $effort : 'low',
            'ai_monthly_budget' => max(0, round((float) ($input['ai_monthly_budget'] ?? 0), 2)),
            'ai_user_monthly_budget' => max(0, round((float) ($input['ai_user_monthly_budget'] ?? 0), 2)),
            'ai_turn_budget' => max(0, round((float) ($input['ai_turn_budget'] ?? 0), 2)),
            'ai_hide_personal' => ! empty($input['ai_hide_personal']) ? 1 : 0,
            'ai_blocked_columns' => trim((string) ($input['ai_blocked_columns'] ?? '')),
        ];

        // the company's slash commands (both forms always send the list; absent = leave as is)
        if (array_key_exists('ai_commands', $input)) {
            [$commands, $error] = AiCommands::normalise(array_values((array) $input['ai_commands']));
            if ($error !== null) {
                return $error;
            }
            $update['ai_commands'] = $commands !== [] ? json_encode($commands, JSON_UNESCAPED_UNICODE) : null;
        }

        if ($uploadPath !== null && $uploadPath !== '') {
            $extension = strtolower(pathinfo((string) ($uploadName ?: $uploadPath), PATHINFO_EXTENSION));
            if (! in_array($extension, self::POLICY_EXTENSIONS, true)) {
                return 'The privacy & policy file must be a PDF, TXT or MD file.';
            }

            $text = self::extractText($uploadPath, $extension);
            if ($text === null || trim($text) === '') {
                return 'No text could be read from the privacy & policy file. Upload a text PDF (not a scan) or paste the text instead.';
            }

            $stored = self::POLICY_DIR.'/policy-'.date('Ymd-His').'.'.$extension;
            Storage::disk('local')->put($stored, (string) file_get_contents($uploadPath));
            if (($old = self::policyFile()) !== null) {
                Storage::disk('local')->delete($old);
            }

            $update['ai_policy_file'] = $stored;
            $policy = $text;
        }

        $policy = self::normalise($policy);
        if (mb_strlen($policy) > (int) config('ai.limits.policy_max_chars')) {
            return 'The privacy & policy text is longer than '.number_format((int) config('ai.limits.policy_max_chars')).' characters. Shorten it: the agent reads all of it with every question.';
        }

        if ($policy !== self::policyText()) {
            $update['ai_policy_updated_at'] = now()->format('Y-m-d H:i:s');
        }
        $update['ai_policy_text'] = $policy !== '' ? $policy : null;

        $before = (array) app(SiteConfig::class)->row();
        DB::table('tbl_config')->where('id', 1)->update($update);
        app(SiteConfig::class)->refresh();

        unset($update['ai_policy_updated_at']);
        AiAudit::settingsChanged(array_intersect_key($before, $update), $update);

        return null;
    }

    /** Remove the uploaded file and the text. */
    public static function removePolicy(): void
    {
        if (($old = self::policyFile()) !== null) {
            Storage::disk('local')->delete($old);
        }

        $before = self::policyText();
        DB::table('tbl_config')->where('id', 1)->update([
            'ai_policy_file' => null,
            'ai_policy_text' => null,
            'ai_policy_updated_at' => now()->format('Y-m-d H:i:s'),
        ]);
        app(SiteConfig::class)->refresh();

        AiAudit::settingsChanged(['ai_policy_text' => $before], ['ai_policy_text' => '']);
    }

    public static function saveUploaded(array $input, ?UploadedFile $file): ?string
    {
        if ($file !== null && ! $file->isValid()) {
            return 'The privacy & policy file could not be uploaded.';
        }

        return self::save($input, $file?->getRealPath(), $file?->getClientOriginalName());
    }

    private static function extractText(string $path, string $extension): ?string
    {
        if ($extension !== 'pdf') {
            $text = (string) file_get_contents($path);

            return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1256,ISO-8859-1');
        }

        try {
            return (new Parser)->parseFile($path)->getText();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** One blank line at most between paragraphs, no trailing spaces: fewer tokens, same meaning. */
    private static function normalise(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $text);
        $text = preg_replace('/[ \x{00A0}]+$/mu', '', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
