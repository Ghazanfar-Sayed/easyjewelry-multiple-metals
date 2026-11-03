<?php

namespace App\Services\Ai;

use App\Support\Legacy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Files attached to an AI Assistant question (tbl_ai_file): a supplier's invoice as a PDF or a
 * photo. Kept privately on the server (storage/app/private/ai/files); the stored conversation holds
 * only a reference to the file ({"type":"ej_file","uuid":…}), which block() turns into the image /
 * document the model reads each time the conversation is sent — the same bytes every time, so the
 * prompt cache stays valid. When the user saves a document from a draft that was read from a file,
 * the file is copied to that document's attachments (attachToDocument()).
 */
class AiFiles
{
    /** media type => extension; what the model can read */
    public const TYPES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    /** documents saved from a draft => the legacy attachment type their files go under (config legacy.attachment_types) */
    public const ATTACHMENT_TYPES = ['tbl_bill' => 3, 'tbl_transaction_currency' => 5, 'tbl_invoice' => 7];

    /** A file the user just picked (not yet sent with a question). */
    public static function store(UploadedFile $upload): array
    {
        $mime = (string) $upload->getMimeType(); // read from the content, not the name
        if (! isset(self::TYPES[$mime])) {
            throw new RuntimeException('Attach a PDF or a photo (JPG, PNG, WebP).');
        }
        $size = (int) $upload->getSize();
        if ($size <= 0 || $size > self::maxBytes()) {
            throw new RuntimeException('The file is larger than '.config('ai.limits.file_mb').' MB. Send a smaller photo or fewer pages.');
        }
        $bytes = (string) file_get_contents($upload->getRealPath());
        if ($mime === 'application/pdf' && self::pdfPages($bytes) > (int) config('ai.limits.file_pages')) {
            throw new RuntimeException('The PDF has more than '.config('ai.limits.file_pages').' pages. Send only the pages of the invoice.');
        }

        $uuid = (string) Str::uuid();
        $path = 'ai/files/'.$uuid.'.'.self::TYPES[$mime];
        Storage::disk('local')->put($path, $bytes);
        $name = mb_substr(trim(str_replace(['/', '\\', "\0"], '-', $upload->getClientOriginalName())) ?: 'file.'.self::TYPES[$mime], 0, 200);
        $sha = hash('sha256', $bytes);

        DB::table('tbl_ai_file')->insert([
            'uuid' => $uuid,
            'userid' => Legacy::userId(),
            'name' => $name,
            'mime' => $mime,
            'size' => $size,
            'sha256' => $sha,
            'path' => $path,
            'created_at' => now(),
            'expires_at' => now()->addDays((int) config('ai.limits.file_days')),
        ]);
        AiAudit::log('file.uploaded', $name, ['uuid' => $uuid, 'mime' => $mime, 'size' => $size, 'sha256' => $sha]);

        return self::card(self::row($uuid));
    }

    /**
     * The user's own files sent with a question (0 = a new chat): not yet sent, or sent in this chat
     * before — a file already sent in another chat is not taken.
     *
     * @param  array<int, mixed>  $uuids
     * @return array<int, object>
     */
    public static function forQuestion(array $uuids, int $conversationId): array
    {
        $uuids = array_values(array_filter(array_slice($uuids, 0, (int) config('ai.limits.files_per_question')), fn ($u) => is_string($u) && Str::isUuid($u)));
        if ($uuids === []) {
            return [];
        }

        return DB::table('tbl_ai_file')->whereIn('uuid', $uuids)->where('userid', Legacy::userId())->whereNull('purged_at')
            ->where(fn ($q) => $q->whereNull('conversation_id')->orWhere('conversation_id', $conversationId))
            ->orderBy('id')->get()->all();
    }

    /** @param  array<int, object>  $files */
    public static function bind(array $files, int $conversationId): void
    {
        DB::table('tbl_ai_file')->whereIn('id', array_map(fn ($f) => $f->id, $files))->update(['conversation_id' => $conversationId]);
        foreach ($files as $file) {
            $file->conversation_id = $conversationId;
        }
    }

    /**
     * What the model receives for a stored {"type":"ej_file"} block: the image or the PDF itself.
     *
     * @return array<string, mixed>
     */
    public static function block(string $uuid): array
    {
        $file = self::row($uuid);
        $bytes = null;
        if ($file !== null && $file->purged_at === null) {
            try {
                $bytes = Storage::disk('local')->get($file->path);
            } catch (Throwable) {
                $bytes = null;
            }
        }
        if ($bytes === null) {
            return ['type' => 'text', 'text' => '[An attached file '.($file !== null ? '"'.$file->name.'" ' : '').'is no longer kept on the server.]'];
        }

        $source = ['type' => 'base64', 'media_type' => $file->mime, 'data' => base64_encode($bytes)];

        return $file->mime === 'application/pdf'
            ? ['type' => 'document', 'source' => $source, 'title' => $file->name]
            : ['type' => 'image', 'source' => $source];
    }

    /** The text of an attached PDF (for SecurityScreen); "" for a photo, or when it cannot be read. */
    public static function text(object $file): string
    {
        if ($file->mime !== 'application/pdf' || $file->purged_at !== null) {
            return '';
        }
        try {
            return mb_substr((new Parser)->parseContent((string) Storage::disk('local')->get($file->path))->getText(), 0, 200000);
        } catch (Throwable) {
            return '';
        }
    }

    public static function row(?string $uuid): ?object
    {
        return is_string($uuid) && Str::isUuid($uuid) ? DB::table('tbl_ai_file')->where('uuid', $uuid)->first() : null;
    }

    /** May the current user open the file: its owner, or whoever may read the AI audit trail. */
    public static function mayView(object $file): bool
    {
        return (int) $file->userid === Legacy::userId() || AiAudit::allowed();
    }

    /** @return array{uuid: string, name: string, mime: string, size: int, url: string} */
    public static function card(object $file): array
    {
        return ['uuid' => $file->uuid, 'name' => $file->name, 'mime' => $file->mime, 'size' => (int) $file->size, 'url' => url('/ai/files/'.$file->uuid)];
    }

    /**
     * The user saved a document from a draft that was read from this file: keep a copy with the
     * document's own attachments, where the usual Attachment(s) button shows it.
     */
    public static function attachToDocument(?string $uuid, string $table, int|string $id): void
    {
        $file = self::row($uuid);
        $folder = attachment_type_folder(self::ATTACHMENT_TYPES[$table] ?? 0);
        if ($file === null || $file->purged_at !== null || ! $folder) {
            return;
        }
        $name = pathinfo($file->name, PATHINFO_FILENAME);
        $target = config('legacy.attachments_dir').'/'.$folder.'/'.((int) $id).'/'.(Str::slug($name) ?: 'supplier-invoice').'.'.self::TYPES[$file->mime];
        Storage::disk('local')->copy($file->path, $target);
    }

    /** Remove the files past their keeping time (scheduled daily); the rows stay for the audit trail. */
    public static function prune(): int
    {
        $old = DB::table('tbl_ai_file')->whereNull('purged_at')->where('expires_at', '<', now())->get(['id', 'path']);
        foreach ($old as $file) {
            Storage::disk('local')->delete($file->path);
        }
        DB::table('tbl_ai_file')->whereIn('id', $old->pluck('id'))->update(['purged_at' => now()]);

        return $old->count();
    }

    public static function maxBytes(): int
    {
        return (int) config('ai.limits.file_mb') * 1024 * 1024;
    }

    /** Page objects in a PDF (counted from the file; good enough for a limit). */
    private static function pdfPages(string $bytes): int
    {
        return (int) preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $bytes);
    }
}
