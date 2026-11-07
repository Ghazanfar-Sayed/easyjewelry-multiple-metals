<?php

namespace App\Services\Ai;

use App\Support\Legacy;
use App\Support\LegacyAccess;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The reports the AI agent builds: tbl_ai_report + a snapshot of the rows in
 * storage/app/private/ai/reports/<uuid>.json (printed and downloaded from it, so what the user
 * prints is what the agent saw). They expire after config('ai.limits.report_days') days.
 */
class AiReports
{
    /**
     * @param  array<int, array{heading: string, columns: array<string>, rows: array<int, array<int, mixed>>}>  $sections
     * @return array{uuid: string, title: string, rows: int}
     */
    public static function create(int $userId, ?int $conversationId, string $title, ?string $subtitle, ?string $notes, array $sections): array
    {
        $uuid = (string) Str::uuid();
        $rows = array_sum(array_map(fn ($s) => count($s['rows']), $sections));

        Storage::disk('local')->put(self::path($uuid), json_encode([
            'uuid' => $uuid,
            'title' => $title,
            'subtitle' => $subtitle,
            'notes' => $notes,
            'created_at' => now()->format('Y-m-d H:i'),
            'created_by' => (string) (Legacy::user()->username ?? ''),
            'sections' => $sections,
        ], JSON_UNESCAPED_UNICODE));

        DB::table('tbl_ai_report')->insert([
            'uuid' => $uuid,
            'userid' => $userId,
            'conversation_id' => $conversationId,
            'title' => mb_substr($title, 0, 255),
            'row_count' => $rows,
            'created_at' => now(),
            'expires_at' => now()->addDays((int) config('ai.limits.report_days')),
        ]);

        AiAudit::log('report.created', $uuid, ['title' => $title, 'rows' => $rows, 'sections' => array_map(fn ($s) => ['heading' => $s['heading'], 'columns' => $s['columns'], 'rows' => count($s['rows'])], $sections)], 'ok', $conversationId);

        return ['uuid' => $uuid, 'title' => $title, 'rows' => $rows];
    }

    /** The snapshot, when it exists and the current user may open it (its owner, admin, or "AI costs of all users"). */
    public static function find(string $uuid): ?array
    {
        if (! Str::isUuid($uuid)) {
            return null;
        }
        $row = DB::table('tbl_ai_report')->where('uuid', $uuid)->first();
        if ($row === null || ($row->expires_at !== null && $row->expires_at < now())) {
            return null;
        }
        if ((int) $row->userid !== Legacy::userId() && Legacy::role() !== 1 && ! LegacyAccess::can(Permissions::AI_USAGE_ALL)) {
            return null;
        }

        $disk = Storage::disk('local');

        return $disk->exists(self::path($uuid)) ? json_decode((string) $disk->get(self::path($uuid)), true) : null;
    }

    public static function csv(array $report): StreamedResponse
    {
        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM: Excel opens Arabic text as UTF-8
            fputcsv($out, [$report['title']]);
            foreach ($report['sections'] as $section) {
                fputcsv($out, []);
                if ($section['heading'] !== '') {
                    fputcsv($out, [$section['heading']]);
                }
                fputcsv($out, $section['columns']);
                foreach ($section['rows'] as $row) {
                    fputcsv($out, array_map(fn ($v) => is_scalar($v) || $v === null ? $v : json_encode($v), $row));
                }
            }
            fclose($out);
        }, self::filename($report, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function xlsx(array $report): StreamedResponse
    {
        return response()->streamDownload(function () use ($report) {
            $writer = new Writer;
            $writer->openToFile('php://output');
            foreach ($report['sections'] as $i => $section) {
                $sheet = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $sheet->setName(self::sheetName($section['heading'] !== '' ? $section['heading'] : 'Section '.($i + 1), $i));
                $writer->addRow(Row::fromValues($section['columns']));
                foreach ($section['rows'] as $row) {
                    $writer->addRow(Row::fromValues(array_map(fn ($v) => is_numeric($v) && ! preg_match('/^0\d/', (string) $v) ? $v + 0 : $v, $row)));
                }
            }
            $writer->close();
        }, self::filename($report, 'xlsx'), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Delete the expired reports and their files (scheduled daily). */
    public static function prune(): int
    {
        $expired = DB::table('tbl_ai_report')->where('expires_at', '<', now())->pluck('uuid');
        foreach ($expired as $uuid) {
            Storage::disk('local')->delete(self::path($uuid));
        }

        return DB::table('tbl_ai_report')->whereIn('uuid', $expired)->delete();
    }

    private static function path(string $uuid): string
    {
        return 'ai/reports/'.$uuid.'.json';
    }

    private static function filename(array $report, string $extension): string
    {
        return (Str::slug(mb_substr($report['title'], 0, 60)) ?: 'report').'-'.date('Ymd').'.'.$extension;
    }

    /** Excel sheet names: 31 characters, no []:*?/\ and unique. */
    private static function sheetName(string $name, int $i): string
    {
        $name = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $name));

        return mb_substr($name, 0, 26).' '.($i + 1);
    }
}
