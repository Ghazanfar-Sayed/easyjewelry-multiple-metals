<?php

namespace App\Services\EInvoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * tbl_einvoice_event: every provider request / response (method, path, HTTP status, duration, error) and every
 * action on a received e-invoice (imported, received, matched, unmatched, linked, ignored, restored, sync). Never a
 * credential: callers pass the path only (no host, no query string with a signature) and details are cut at
 * 64 KB. Logging never breaks the work it records.
 */
class EventLog
{
    public const MAX_DETAILS = 65536;

    public const HTTP = 'http';

    public const SYNC = 'sync';

    public const IMPORTED = 'imported';

    public const RECEIVED = 'received';

    public const MATCHED = 'matched';

    public const UNMATCHED = 'unmatched';

    public const LINKED = 'linked';

    public const IGNORED = 'ignored';

    public const RESTORED = 'restored';

    public const PARTY = 'party';

    public static function http(string $provider, string $method, string $path, ?int $status, int $durationMs, ?string $error = null, mixed $details = null): void
    {
        self::write([
            'provider' => $provider,
            'event' => self::HTTP,
            'method' => strtoupper($method),
            'path' => mb_substr($path, 0, 255),
            'http_status' => $status,
            'duration_ms' => $durationMs,
            'error' => $error !== null ? mb_substr($error, 0, 1000) : null,
            'details' => self::encode($details),
        ]);
    }

    public static function action(string $event, ?int $inboundId, ?int $userId, mixed $details = null, ?string $provider = null, ?string $error = null): void
    {
        self::write([
            'provider' => $provider,
            'event' => $event,
            'inbound_id' => $inboundId,
            'user_id' => $userId ?: null,
            'error' => $error !== null ? mb_substr($error, 0, 1000) : null,
            'details' => self::encode($details),
        ]);
    }

    /** JSON of $details, cut to MAX_DETAILS (a cut body is kept as its start with a marker). */
    public static function encode(mixed $details): ?string
    {
        if ($details === null) {
            return null;
        }
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;
        $json = is_string($details) ? $details : json_encode($details, $flags);
        if ($json === false) {
            return null;
        }
        if (strlen($json) > self::MAX_DETAILS) {
            $json = json_encode(['truncated' => true, 'bytes' => strlen($json), 'start' => mb_strcut($json, 0, self::MAX_DETAILS - 200)], $flags);
        }

        return $json === false ? null : $json;
    }

    private static function write(array $row): void
    {
        try {
            DB::table('tbl_einvoice_event')->insert($row + ['created_at' => date('Y-m-d H:i:s')]);
        } catch (Throwable $e) {
            Log::warning('E-invoicing event log failed: '.$e->getMessage());
        }
    }
}
