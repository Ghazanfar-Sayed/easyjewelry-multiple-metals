<?php

namespace App\Filament\Resources\Support;

use App\Support\Attachments;
use App\Support\HedgeFixingVoucher;
use App\Support\RcmPrint;
use App\Support\TaxInvoice;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;

/**
 * Header actions shared by the read-only document view pages (the Filament replacements of the
 * legacy view*.php document pages).
 *
 *  - print()       : the legacy print page (voucherc.php / voucherm.php) in a new tab;
 *  - ftaPrint()    : the same print in the full FTA tax-invoice format (?format=fta, TaxInvoice::ftaLayout());
 *  - rcmPrint()    : the reverse charge (RCM) sheet of an invoice / bill (?format=rcm, RcmPrint);
 *  - attachments() : modals/modalattachment.php: list, download (/admin/download/attachment/...),
 *                    upload and delete the files of a record, in the classic folders
 *                    (App\Support\Attachments).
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
     * The RCM (reverse charge) print of an invoice / bill next to print() and ftaPrint() ($url + ?format=rcm,
     * App\Support\RcmPrint). Greyed out, with the reason, on a document whose VAT includes the gold value.
     */
    public static function rcmPrint(string $url, string $kind, Model $record): Action
    {
        $problem = RcmPrint::problem($kind, $record);

        return Action::make('printRcm')
            ->label(RcmPrint::LABEL)
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('success')
            ->outlined()
            ->visible(RcmPrint::offered($kind, $record))
            ->disabled($problem !== null)
            ->tooltip($problem ?? RcmPrint::TOOLTIP)
            ->url(RcmPrint::url($url), shouldOpenInNewTab: true)
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'print'));
    }

    /**
     * Files of one record, like ajax/ajaxgetattachmentpath.php listed them, with the panel download
     * link (/admin/download/attachment/<type>/<id>/<name>).
     *
     * @return array<int, array{name: string, url: string, size: int}>
     */
    public static function files(int $type, int|string $id): array
    {
        return Attachments::files($type, $id);
    }

    /**
     * modals/modalattachment.php as an action: a modal listing the record's files (download, delete)
     * with an upload field. $id is the record id; leave it null for a table row action (the row's key).
     * Same folders as the classic modal (App\Support\Attachments); needs the permission of the pages
     * showing that attachment type (Attachments::canAccess()).
     */
    public static function attachments(int $type, int|string|null $id = null): Action
    {
        $key = fn (?Model $record): int => (int) ($id ?? $record?->getKey());

        return Action::make('attachments')
            ->label('Attachment(s)')
            ->icon(Heroicon::OutlinedPaperClip)
            ->color(fn (?Model $record): string => Attachments::count($type, $key($record)) > 0 ? 'success' : 'gray')
            ->badge(fn (?Model $record): ?int => Attachments::count($type, $key($record)) ?: null)
            ->authorize(fn (): bool => Attachments::canAccess($type))
            ->modalHeading('Attachment(s)')
            ->modalIcon(Heroicon::OutlinedPaperClip)
            ->modalContent(fn (Action $action, ?Model $record) => view('filament.documents.attachments', [
                'files' => Attachments::files($type, $key($record)),
                'action' => $action,
            ]))
            ->schema([
                FileUpload::make('files')
                    ->label('Upload')
                    ->helperText('PDF, JPG, JPEG or PNG. A file with the name of an existing attachment replaces it.')
                    ->multiple()
                    ->required()
                    ->storeFiles(false)
                    ->acceptedFileTypes(Attachments::MIME_TYPES),
            ])
            ->modalSubmitActionLabel('Upload')
            ->modalCancelActionLabel('Close')
            ->action(function (array $data, ?Model $record, Action $action) use ($type, $key): void {
                $stored = [];
                foreach ((array) ($data['files'] ?? []) as $upload) {
                    if (! $upload instanceof UploadedFile) {
                        continue;
                    }
                    try {
                        $stored[] = Attachments::store($type, $key($record), $upload);
                    } catch (InvalidArgumentException $e) {
                        Notification::make()->danger()->title('Attachment(s) upload not complete !')
                            ->body($e->getMessage())->send();
                        $action->halt();
                    }
                }

                Notification::make()->success()
                    ->title(count($stored) === 1 ? 'Attachment uploaded' : count($stored).' attachments uploaded')
                    ->send();
            })
            ->registerModalActions([
                Action::make('deleteAttachment')
                    ->label('Delete')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->iconButton()
                    ->tooltip('Remove')
                    ->authorize(fn (): bool => Attachments::canAccess($type))
                    ->requiresConfirmation()
                    ->modalHeading('Delete attachment')
                    ->modalDescription(fn (array $arguments): string => 'Are you sure you want to delete '.($arguments['name'] ?? 'this attachment').' ?')
                    ->modalSubmitActionLabel('Delete')
                    ->action(function (array $arguments, ?Model $record) use ($type, $key): void {
                        if (Attachments::deleteFile($type, $key($record), (string) ($arguments['name'] ?? ''))) {
                            Notification::make()->success()->title('Attachment deleted')->send();
                        } else {
                            Notification::make()->warning()->title('Attachment not found')->send();
                        }
                    }),
            ]);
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
