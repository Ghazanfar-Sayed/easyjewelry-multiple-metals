<?php

namespace App\Filament\Resources\Support;

use App\Support\HedgeFixingVoucher;
use App\Support\TaxInvoice;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Header actions shared by the read-only document view pages (the Filament replacements of the
 * legacy view*.php document pages).
 *
 *  - print()       : the legacy print page (voucherc.php / voucherm.php) in a new tab;
 *  - ftaPrint()    : the same print in the full FTA tax-invoice format (?format=fta, TaxInvoice::ftaLayout());
 *  - attachments() : modals/modalattachment.php as a read-only listing. The download links are the
 *                    ones ajax/ajaxgetattachmentpath.php produced
 *                    (/downloadattachment?file=<id>/<name>&type=<n>), and uploading / deleting stays
 *                    on the classic list page, which is linked from the modal footer.
 */
class DocumentViewActions
{
    /** "Print" header action opening a legacy print page in a new tab (needs the resource's print permission). */
    public static function print(string $url, string $label = 'Print'): Action
    {
        return Action::make('print')
            ->label($label)
            ->icon(Heroicon::OutlinedPrinter)
            ->color('success')
            ->url($url, shouldOpenInNewTab: true)
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'print'));
    }

    /**
     * "Print hedge voucher": the Sales / Purchase Fixing Hedge Voucher (App\Support\HedgeFixingVoucher)
     * of a fixing, or of the fixings a hedged invoice / bill / opening raised. Shown only when there is
     * a fixing; needs the print permission of the source (fix_metal / invoice / bill / opening .print).
     */
    public static function hedgeVoucher(string $source, int|string $id): Action
    {
        return Action::make('printHedgeVoucher')
            ->label('Print hedge voucher')
            ->icon(Heroicon::OutlinedPrinter)
            ->color('success')
            ->outlined()
            ->url(HedgeFixingVoucher::url($source, $id), shouldOpenInNewTab: true)
            ->visible(fn (): bool => HedgeFixingVoucher::exists($source, $id))
            ->authorize(fn (): bool => HedgeFixingVoucher::canPrint($source));
    }

    /**
     * The second print button next to print(): the same sheet in the full FTA tax-invoice format
     * ($url + ?format=fta). $kind: invoice / salesreturn / purchasereturn / bill (TaxInvoice::ftaPrintLabel()).
     */
    public static function ftaPrint(string $url, string $kind = 'invoice'): Action
    {
        return Action::make('printFta')
            ->label(TaxInvoice::ftaPrintLabel($kind))
            ->icon(Heroicon::OutlinedDocumentCheck)
            ->color('success')
            ->outlined()
            ->tooltip(TaxInvoice::FTA_PRINT_TOOLTIP)
            ->url(TaxInvoice::ftaUrl($url), shouldOpenInNewTab: true)
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'print'));
    }

    /**
     * Files of one record, exactly like ajax/ajaxgetattachmentpath.php listed them.
     *
     * @return array<int, array{name: string, url: string, size: int}>
     */
    public static function files(int $type, int|string $id): array
    {
        $folder = attachment_type_folder($type);
        if (! $folder) {
            return [];
        }

        $dir = config('legacy.attachments_dir').'/'.$folder.'/'.((int) $id);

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
                'url' => url('/downloadattachment').'?file='.urlencode(((int) $id).'/'.$name).'&type='.urlencode((string) $type),
                'size' => (int) (Storage::disk('local')->size($path) ?? 0),
            ];
        }

        return $files;
    }

    /**
     * The legacy "Attachment(s)" paper-clip button as a header action: a modal listing the files
     * with their download links. $manageUrl is the classic list page that still uploads / deletes.
     */
    public static function attachments(int $type, int|string $id, ?string $manageUrl = null): Action
    {
        $files = fn (): array => self::files($type, $id);

        return Action::make('attachments')
            ->label('Attachment(s)')
            ->icon(Heroicon::OutlinedPaperClip)
            ->color(fn (): string => $files() === [] ? 'gray' : 'success')
            ->badge(fn (): ?int => count($files()) ?: null)
            ->modalHeading('Attachment(s)')
            ->modalIcon(Heroicon::OutlinedPaperClip)
            ->modalContent(fn () => view('filament.documents.attachments', [
                'files' => $files(),
                'manageUrl' => $manageUrl,
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Close');
    }

    /** Legacy d/m/Y with the 0000-00-00 / 1970-01-01 guards the legacy pages used. */
    public static function date(mixed $value, bool $treatEpochAsEmpty = false): string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return '';
        }
        if ($treatEpochAsEmpty && str_starts_with($value, '1970-01-01')) {
            return '';
        }
        $ts = strtotime(str_replace('/', '-', $value));

        return $ts ? date('d/m/Y', $ts) : '';
    }

    /** number_format($v, cfg('amount_accuracy')) followed by the currency abbreviation. */
    public static function money(mixed $value, int|string|null $currency = 1): string
    {
        return number_format((float) $value, (int) cfg('amount_accuracy')).' '.fetchcurrencyabb($currency ?: 1);
    }

    /** number_format($v, cfg('weight_accuracy')).' g' */
    public static function weight(mixed $value): string
    {
        return number_format((float) $value, (int) cfg('weight_accuracy')).' g';
    }

    /** Branch name of the record, the bold label the legacy cards showed top right. */
    public static function branchName(Model $record): string
    {
        return (string) fetchbranchname($record->branch ?? 0);
    }
}
