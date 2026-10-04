<?php

namespace App\Filament\Resources\InvoiceAudits\Pages;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Filament\Support\InvoiceAuditDiff;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * One audit event: the change list plus the invoice before/after the action,
 * with every changed value highlighted (legacy invoiceauditdetail.php).
 * ViewSalesReturnAudit reuses it through the TABLE / DIFF constants.
 */
class ViewInvoiceAudit extends ViewRecord
{
    protected static string $resource = InvoiceAuditResource::class;

    protected string $view = 'filament.resources.invoice-audit.view';

    /** Table class carrying SERVICE / DOC_URL / DOC_TABLE. */
    public const TABLE = InvoiceAuditsTable::class;

    public const DIFF = InvoiceAuditDiff::class;

    /** @return class-string<\App\Services\InvoiceAuditService> */
    public function getService(): string
    {
        return static::TABLE::SERVICE;
    }

    public function getDocId(): int
    {
        return (int) $this->getRecord()->{$this->getService()::DOC_ID_COLUMN};
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getService()::NOUN.' #'.$this->getDocId().' — '.$this->getRecord()->action;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $record = $this->getRecord();

        return $this->getService()::userName($record->user_id).' · '.date('d/M/Y H:i', strtotime((string) $record->event_at))
            .' · '.(fetchbranchname($record->branch) ?? 'Branch '.$record->branch);
    }

    protected function getHeaderActions(): array
    {
        $noun = $this->getService()::NOUN;

        return [
            Action::make('document')
                ->label('Open '.strtolower($noun))
                ->icon(Heroicon::OutlinedPrinter)
                ->url(fn () => url(static::TABLE::DOC_URL.$this->getDocId()), shouldOpenInNewTab: true)
                ->visible(fn () => static::TABLE::DOC_URL !== null && DB::table(static::TABLE::DOC_TABLE)->where('id', $this->getDocId())->exists()),
            Action::make('history')
                ->label('All events of this '.strtolower($noun))
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->url(fn () => static::getResource()::urlForDocument($this->getDocId())),
        ];
    }

    /** @return array<int, array{field: string, before: string, after: string}> */
    public function getChanges(): array
    {
        $changes = json_decode((string) $this->getRecord()->changes_json, true);

        return is_array($changes) ? $changes : [];
    }

    public function getDiff(): array
    {
        $record = $this->getRecord();
        $snapshot = json_decode((string) $record->snapshot_json, true);
        $previous = json_decode((string) $record->previous_json, true);

        return static::DIFF::build(is_array($previous) ? $previous : null, is_array($snapshot) ? $snapshot : null, (string) $record->action);
    }

    public function getLineFields(): array
    {
        return static::DIFF::LINE_FIELDS;
    }

    public function getSnapshotTitle(): string
    {
        return $this->getService()::snapshotTitle((string) $this->getRecord()->action);
    }

    public function getActionColor(): string
    {
        return InvoiceAuditsTable::actionColor((string) $this->getRecord()->action);
    }
}
