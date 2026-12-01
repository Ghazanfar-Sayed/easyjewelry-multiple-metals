<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Document / party attachments, shared by the classic UI (modals/modalattachment.php upload,
 * ajax/ajaxdeleteattachment.php, ajax/ajaxgetattachmentpath.php, downloadattachment.php) and the
 * Filament panel (DocumentViewActions::attachments(), /admin/download/attachment/...).
 *
 * Files live on the "local" disk under <legacy.attachments_dir>/<folder>/<record id>/<original name>,
 * the folder coming from the legacy attachmenttype id (config legacy.attachment_types, 1..7 in the
 * legacy app). Both UIs read and write the same folders, so a file uploaded in one shows in the other.
 */
class Attachments
{
    /** The extensions modals/modalattachment.php accepted. */
    public const EXTENSIONS = ['pdf', 'jpeg', 'png', 'jpg'];

    /** The MIME types of those extensions (Filament FileUpload::acceptedFileTypes()). */
    public const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png'];

    /**
     * Attachment type => the legacy list pages showing its paper-clip button (and their Filament
     * replacements, which share the same permission). A user who may open one of them may use the
     * attachments of that type.
     */
    public const PAGES = [
        1 => ['vieworders'],
        2 => ['viewexpenses', 'viewexpenses1'],
        3 => ['viewbills'],
        4 => ['viewparties'],
        5 => ['viewtransactionsc'],
        6 => ['viewtransactionsm'],
        7 => ['viewinvoices', 'viewcurrencies'],
        8 => ['viewsalesreturns'],
    ];

    /** @var array<string, int> files per "<type>/<id>", cleared on every upload / delete */
    protected static array $counts = [];

    /** attachmenttype id => folder name (null when unknown). */
    public static function folder(int|string|null $type): ?string
    {
        return attachment_type_folder($type);
    }

    /** <attachments_dir>/<folder>/<id> on the local disk, or null for an unknown type / id. */
    public static function dir(int|string|null $type, int|string|null $id): ?string
    {
        $folder = self::folder($type);
        $id = (int) $id;

        return $folder && $id > 0 ? config('legacy.attachments_dir').'/'.$folder.'/'.$id : null;
    }

    /**
     * The disk path of "<id>/<name>" (the legacy ?file= / path value) or null when the type is unknown
     * or the value tries to leave the folder. It does not check that the file exists.
     */
    public static function path(int|string|null $type, string $file): ?string
    {
        $folder = self::folder($type);
        if (! $folder || $file === '' || str_contains($file, '..')) {
            return null;
        }

        return config('legacy.attachments_dir').'/'.$folder.'/'.$file;
    }

    /** The disk path of one file of a record (null when the name is not a plain file name). */
    public static function filePath(int|string|null $type, int|string|null $id, string $name): ?string
    {
        $dir = self::dir($type, $id);
        if (! $dir || ! self::validName($name)) {
            return null;
        }

        return $dir.'/'.$name;
    }

    /**
     * Files of one record, like ajax/ajaxgetattachmentpath.php listed them, with the panel download URL.
     *
     * @return array<int, array{name: string, size: int, url: string}>
     */
    public static function files(int|string|null $type, int|string|null $id): array
    {
        $dir = self::dir($type, $id);
        if (! $dir) {
            return [];
        }

        try {
            $paths = Storage::disk('local')->files($dir);
        } catch (\Throwable) {
            return [];
        }

        $files = [];
        foreach ($paths as $path) {
            $name = basename($path);
            $files[] = [
                'name' => $name,
                'size' => (int) (Storage::disk('local')->size($path) ?? 0),
                'url' => self::downloadUrl($type, $id, $name),
            ];
        }

        return $files;
    }

    /** Number of files of a record: legacy count(glob("attachments/<folder>/<id>/*")). */
    public static function count(int|string|null $type, int|string|null $id): int
    {
        $dir = self::dir($type, $id);
        if (! $dir) {
            return 0;
        }

        try {
            return self::$counts[$dir] ??= count(Storage::disk('local')->files($dir));
        } catch (\Throwable) {
            return 0;
        }
    }

    /** True when the extension is one modals/modalattachment.php accepted. */
    public static function allowedExtension(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    /**
     * Store one uploaded file under the record's folder with its original name (an existing file of
     * that name is replaced, as in the legacy app). Returns the stored name.
     *
     * @throws InvalidArgumentException for an unknown type / id or a refused extension
     */
    public static function store(int|string|null $type, int|string|null $id, UploadedFile $upload): string
    {
        $dir = self::dir($type, $id);
        $name = basename(str_replace('\\', '/', (string) $upload->getClientOriginalName()));
        if (! $dir || ! self::validName($name)) {
            throw new InvalidArgumentException('Attachment(s) upload not complete !');
        }
        if (! self::allowedExtension($name)) {
            throw new InvalidArgumentException('Make sure the extension is .pdf, .jpeg, .jpg or .png');
        }

        Storage::disk('local')->makeDirectory($dir);
        Storage::disk('local')->putFileAs($dir, $upload, $name);
        self::forget($dir);

        return $name;
    }

    /** Delete "<id>/<name>" (the legacy path value); false when there was nothing to delete. */
    public static function delete(int|string|null $type, string $file): bool
    {
        $path = self::path($type, $file);
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return false;
        }

        Storage::disk('local')->delete($path);
        self::forget(dirname($path));

        return true;
    }

    /** Delete one file of a record by its name. */
    public static function deleteFile(int|string|null $type, int|string|null $id, string $name): bool
    {
        return self::validName($name) && (int) $id > 0 ? self::delete($type, ((int) $id).'/'.$name) : false;
    }

    /**
     * May the signed-in user use the attachments of this type? The legacy app let every signed-in user
     * upload / delete / download them from the list pages; the panel asks that the user may open one of
     * those pages (self::PAGES), the same check the page itself makes.
     */
    public static function canAccess(int|string|null $type): bool
    {
        $pages = self::PAGES[(int) $type] ?? null;

        return $pages !== null && self::folder($type) !== null && LegacyAccess::allows($pages);
    }

    /** The panel download URL (/admin/download/attachment/<type>/<id>/<name>). */
    public static function downloadUrl(int|string|null $type, int|string|null $id, string $name): string
    {
        return route('admin.download.attachment', ['type' => (int) $type, 'id' => (int) $id, 'name' => $name]);
    }

    /** A plain file name: no folder part, not "." / "..". */
    protected static function validName(string $name): bool
    {
        return $name !== '' && $name !== '.' && ! str_contains($name, '..')
            && ! str_contains($name, '/') && ! str_contains($name, '\\');
    }

    protected static function forget(string $dir): void
    {
        unset(self::$counts[$dir]);
    }
}
