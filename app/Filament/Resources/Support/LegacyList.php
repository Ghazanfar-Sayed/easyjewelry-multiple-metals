<?php

namespace App\Filament\Resources\Support;

use App\Filament\Pages\Barcodes\PrintBatch;
use App\Filament\Support\ClosingDateFields;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use App\Support\PostedDocument;
use App\Support\RcmPrint;
use App\Support\TaxInvoice;
use App\Support\VoidedDocument;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

/**
 * Column / filter / action builders shared by the list-only resources that
 * replace the legacy "view*" pages for transactional documents.
 */
class LegacyList
{
    /** Legacy date('d/M/Y', strtotime($d)) with the 0000-00-00 guard. */
    public static function fmtDate(?string $value, string $format = 'd/M/Y'): string
    {
        $value = trim((string) $value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) {
            return '';
        }
        $ts = strtotime(str_replace('/', '-', $value));

        return $ts ? date($format, $ts) : '';
    }

    /** The red bold "Date" column every legacy list starts with. */
    public static function dateColumn(string $name = 'date', string $label = 'Date'): TextColumn
    {
        return TextColumn::make($name)->label($label)->sortable()
            ->formatStateUsing(fn ($state) => self::fmtDate($state))
            ->weight('bold')->color('danger');
    }

    /** created_at / edited_at style timestamp column (d/M/Y h:i A). */
    public static function timestampColumn(string $name, string $label, string $format = 'd/M/Y h:i A'): TextColumn
    {
        return TextColumn::make($name)->label($label)->sortable()
            ->formatStateUsing(fn ($state) => self::fmtDate($state, $format))
            ->toggleable();
    }

    /** number_format($v, accuracy) followed by a bold unit / currency abbreviation. */
    public static function amount(float|int|string|null $value, int $accuracy, ?string $unit): HtmlString
    {
        return new HtmlString(number_format((float) $value, $accuracy).' <b>'.e((string) $unit).'</b>');
    }

    /** End-aligned, like the quantity and money columns, so digits and units line up (tabular figures in ej-filament-layout.css). */
    public static function weightColumn(string $name, string $label): TextColumn
    {
        $accuracy = (int) cfg('weight_accuracy');

        return TextColumn::make($name)->label($label)->sortable()->alignEnd()
            ->formatStateUsing(fn ($state) => self::amount($state, $accuracy, 'g'))->html();
    }

    public static function quantityColumn(string $name = 'totalquantity', string $label = 'Total Quantity'): TextColumn
    {
        return TextColumn::make($name)->label($label)->sortable()->alignEnd()
            ->formatStateUsing(fn ($state) => new HtmlString(e((string) $state).' <b>Pc(s)</b>'))->html();
    }

    /** Amount column in the record's currency (fetchcurrencyabb($record->currency)). */
    public static function moneyColumn(string $name, string $label, string $currencyAttribute = 'currency'): TextColumn
    {
        $accuracy = (int) cfg('amount_accuracy');

        return TextColumn::make($name)->label($label)->sortable()->alignEnd()
            ->formatStateUsing(fn ($state, Model $record) => self::amount($state, $accuracy, fetchcurrencyabb($record->{$currencyAttribute})))
            ->html();
    }

    public static function partyColumn(string $name = 'party', string $label = 'Party Name'): TextColumn
    {
        return TextColumn::make($name)->label($label)
            ->state(fn (Model $record) => fetchpartyname($record->{$name}));
    }

    public static function userColumn(string $name, string $label, bool $bold = false): TextColumn
    {
        $column = TextColumn::make($name)->label($label)
            ->state(fn (Model $record) => fetchusername($record->{$name}));

        return $bold ? $column->weight('bold') : $column;
    }

    /** An invoice's salesman (tbl_salesman, not a user). */
    public static function salesmanColumn(string $name = 'salesman', string $label = 'Salesman'): TextColumn
    {
        return TextColumn::make($name)->label($label)->weight('bold')
            ->state(fn (Model $record) => fetchsalesmanname($record->{$name}));
    }

    public static function branchColumn(string $name = 'branch', string $label = 'Branch'): TextColumn
    {
        return TextColumn::make($name)->label($label)->weight('bold')
            ->state(fn (Model $record) => fetchbranchname($record->{$name}));
    }

    /** Legacy <font color=red>Unfix</font> / <font color=green>Fix</font>. */
    public static function fixUnfixColumn(string $name, string $label = 'Type'): TextColumn
    {
        return TextColumn::make($name)->label($label)->badge()
            ->formatStateUsing(fn ($state) => (int) $state === 2 ? 'Fix' : 'Unfix')
            ->color(fn ($state) => (int) $state === 2 ? 'success' : 'danger');
    }

    /** Legacy <font color=red>Pay</font> / <font color=green>Receive</font>. */
    public static function payReceiveColumn(string $name = 'type', string $label = 'Type'): TextColumn
    {
        return TextColumn::make($name)->label($label)->badge()
            ->formatStateUsing(fn ($state) => match ((int) $state) {
                1 => 'Pay', 2 => 'Receive', default => ''
            })
            ->color(fn ($state) => (int) $state === 1 ? 'danger' : 'success');
    }

    /** Legacy count(glob("attachments/<folder>/<id>/*")) on the private local disk. */
    public static function attachmentCount(string $folder, int|string $id): int
    {
        try {
            return count(Storage::disk('local')->files(config('legacy.attachments_dir').'/'.$folder.'/'.$id));
        } catch (\Throwable) {
            return 0;
        }
    }

    /** "Attachment(s)" badge: grey when 0, green when files exist. */
    public static function attachmentColumn(string $folder): TextColumn
    {
        return TextColumn::make('attachments')->label('Attachment(s)')->badge()
            ->icon(Heroicon::OutlinedPaperClip)
            ->state(fn (Model $record) => self::attachmentCount($folder, $record->id))
            ->color(fn ($state) => (int) $state > 0 ? 'success' : 'gray');
    }

    /** checkbarcodingstatusbyinid() badge + the legacy eye link to barcodeitemsshow. */
    public static function barcodingStatusColumn(int $inType): TextColumn
    {
        return TextColumn::make('barcoding_status')->label('Barcoding Status')->badge()
            ->state(fn (Model $record) => str_contains(checkbarcodingstatusbyinid($inType, $record->id), 'In-complete') ? 'In-complete' : 'Complete')
            ->color(fn ($state) => $state === 'Complete' ? 'success' : 'danger')
            ->url(fn (Model $record) => PrintBatch::getUrl(['type' => $inType, 'id' => $record->id]))
            ->tooltip('Show barcode items');
    }

    /**
     * Legacy "<b>Type > [Sub-account > ]</b>Account name[ (CUR)][ (Branch)]" path
     * used by the bank-transfer, cheque and journal lists.
     */
    public static function accountPath(int|string|null $accountId, bool $withCurrency = false, bool $withBranch = false): string
    {
        $rowaccount = DB::table('tbl_account')->where('id', (int) $accountId)->first();
        $typeacc = accounttypename($rowaccount->type ?? 0);

        if (($rowaccount->type ?? null) == ($rowaccount->parentcategory ?? null)) {
            $html = '<b>'.e($typeacc).' > </b>'.e((string) fetchaccountname($accountId));
        } else {
            $html = '<b>'.e($typeacc).' > '.e((string) fetchsubaccountname($rowaccount->parentcategory ?? 0)).' > </b>'.e((string) fetchaccountname($accountId));
        }

        if ($withCurrency) {
            $html .= ' ('.e((string) fetchcurrencyabb($rowaccount->currency ?? 0)).')';
        }
        if ($withBranch) {
            $html .= ' ('.e((string) fetchbranchname($rowaccount->branch ?? 0)).')';
        }

        return $html;
    }

    /** Branch filter: only the branches the user may see (all when Legacy::branch() === 0). */
    public static function branchFilter(string $column = 'branch'): SelectFilter
    {
        return SelectFilter::make($column)->label('Branch')
            ->options(fn () => Legacy::visibleBranches()->pluck('name', 'id')->all())
            ->visible(fn () => Legacy::branch() === 0);
    }

    /** From / until date-range filter on a `date` column. */
    public static function dateRangeFilter(string $column = 'date'): Filter
    {
        return Filter::make('date_range')->label('Date')
            ->schema([
                DatePicker::make('from')->label('From')->native(false)->displayFormat('d/m/Y'),
                DatePicker::make('until')->label('Until')->native(false)->displayFormat('d/m/Y'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data) => $query
                ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate($column, '>=', $d))
                ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate($column, '<=', $d)))
            ->indicateUsing(function (array $data): array {
                $out = [];
                if ($data['from'] ?? null) {
                    $out[] = 'From '.self::fmtDate($data['from'], 'd/m/Y');
                }
                if ($data['until'] ?? null) {
                    $out[] = 'Until '.self::fmtDate($data['until'], 'd/m/Y');
                }

                return $out;
            });
    }

    /** A row button that simply links to a legacy page (print / view / edit). */
    public static function link(string $name, string $label, Closure $url, string $color, $icon, bool $newTab = false): Action
    {
        return Action::make($name)->label($label)->icon($icon)->color($color)
            ->url($url)->openUrlInNewTab($newTab);
    }

    /** Print / view / edit / delete follow the role permission of the resource they are shown in (ResourcePermission). */
    public static function printLink(Closure $url): Action
    {
        return self::link('print', 'Print', $url, 'success', Heroicon::OutlinedPrinter, true)
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'print'));
    }

    /**
     * The row's second print: the same sheet in the full FTA tax-invoice format (?format=fta). Short
     * "FTA" label next to Print; the full name (TaxInvoice::ftaPrintLabel()) and what it adds on hover.
     */
    public static function ftaPrintLink(Closure $url, string $kind = 'invoice'): Action
    {
        return self::link('printFta', 'FTA', fn ($record) => TaxInvoice::ftaUrl((string) $url($record)), 'success', Heroicon::OutlinedDocumentCheck, true)
            ->tooltip(TaxInvoice::ftaPrintLabel($kind).'. '.TaxInvoice::FTA_PRINT_TOOLTIP)
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'print'));
    }

    /** The row's RCM (reverse charge) print, ?format=rcm (App\Support\RcmPrint); greyed out with the reason where it has none. */
    public static function rcmPrintLink(Closure $url, string $kind): Action
    {
        return self::link('printRcm', 'RCM', fn ($record) => RcmPrint::url((string) $url($record)), 'success', Heroicon::OutlinedDocumentText, true)
            ->visible(fn ($record) => RcmPrint::offered($kind, $record))
            ->disabled(fn ($record) => RcmPrint::problem($kind, $record) !== null)
            ->tooltip(fn ($record) => RcmPrint::problem($kind, $record) ?? RcmPrint::LABEL.'. '.RcmPrint::TOOLTIP)
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'print'));
    }

    public static function viewLink(Closure $url): Action
    {
        return self::link('view', 'View', $url, 'info', Heroicon::OutlinedEye)
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'view'));
    }

    public static function editLink(Closure $url): Action
    {
        return self::link('edit', 'Edit', $url, 'warning', Heroicon::OutlinedPencilSquare)
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'edit'));
    }

    /**
     * The legacy swal("Are you sure?") + ajaxdelete(type) button.
     * $what is the noun used in the legacy confirmation text.
     * A record in a closed period also asks for the closing-date password (App\Support\ClosingDate).
     */
    public static function deleteAction(int $type, string $what, string $name = 'delete'): Action
    {
        return Action::make($name)->label('Delete')
            ->icon(Heroicon::OutlinedTrash)->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Are you sure?')
            ->modalDescription('Once deleted, you will not be able to recover the '.$what.' !')
            ->modalSubmitActionLabel('Delete')
            ->schema(fn (Model $record) => ClosingDateFields::deleteSchema($type, $record->getKey()))
            ->authorize(fn ($livewire) => ResourcePermission::allows($livewire, 'delete'))
            // FTA plan R1.6: a voided document stays under its number; e-invoicing: a posted one is final
            ->hidden(fn (Model $record) => VoidedDocument::rowVoided($record) || PostedDocument::rowPosted($record))
            // 2026-11-18: an invoice, return or bill is deleted by an administrator only (others void it)
            ->disabled(fn () => ! VoidedDocument::canDelete($type))
            ->tooltip(fn () => VoidedDocument::canDelete($type) ? null : VoidedDocument::ADMIN_ONLY_DELETE)
            ->action(function (Model $record, array $data, Action $action) use ($type, $what) {
                if (! VoidedDocument::canDelete($type)) {
                    Notification::make()->danger()->title('Not deleted !')->body(VoidedDocument::ADMIN_ONLY_DELETE.'.')->send();
                    $action->halt();
                }
                if (! ClosingDateFields::authorizeDeleteWith($type, $record->getKey(), $data)) {
                    $action->halt();
                }
                app(LegacyDeleter::class)->delete($type, (int) $record->getKey(), Legacy::userId());
                Notification::make()->success()->title(ucfirst($what).' deleted')->send();
            });
    }
}
