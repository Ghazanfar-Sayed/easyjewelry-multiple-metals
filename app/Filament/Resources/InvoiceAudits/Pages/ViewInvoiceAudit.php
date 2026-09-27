<?php

namespace App\Filament\Resources\InvoiceAudits\Pages;

use App\Filament\Resources\InvoiceAudits\InvoiceAuditResource;
use App\Filament\Resources\InvoiceAudits\Tables\InvoiceAuditsTable;
use App\Filament\Support\InvoiceAuditDiff;
use App\Services\InvoiceAuditService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/**
 * One audit event: the change list plus the invoice before/after the action,
 * with every changed value highlighted (legacy invoiceauditdetail.php).
 */
class ViewInvoiceAudit extends ViewRecord
{
    protected static string $resource = InvoiceAuditResource::class;

    protected string $view = 'filament.resources.invoice-audit.view';

    public function getTitle(): string|Htmlable
    {
        return 'Invoice #'.$this->getRecord()->invoice_id.' — '.$this->getRecord()->action;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $record = $this->getRecord();

        return InvoiceAuditService::userName($record->user_id).' · '.date('d/M/Y H:i', strtotime((string) $record->event_at))
            .' · '.(fetchbranchname($record->branch) ?? 'Branch '.$record->branch);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('invoice')
                ->label('Open invoice')
                ->icon(Heroicon::OutlinedPrinter)
                ->url(fn () => url('/invoice?id='.$this->getRecord()->invoice_id), shouldOpenInNewTab: true)
                ->visible(fn () => DB::table('tbl_invoice')->where('id', $this->getRecord()->invoice_id)->exists()),
            Action::make('history')
                ->label('All events of this invoice')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->url(fn () => InvoiceAuditResource::urlForInvoice((int) $this->getRecord()->invoice_id)),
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

        return InvoiceAuditDiff::build(is_array($previous) ? $previous : null, is_array($snapshot) ? $snapshot : null, (string) $record->action);
    }

    public function getSnapshotTitle(): string
    {
        return match ((string) $this->getRecord()->action) {
            'Deleted' => 'Invoice at the time it was deleted',
            'Added' => 'Invoice when it was added',
            'Printed' => 'Invoice when it was printed',
            default => 'Invoice after this action',
        };
    }

    public function getActionColor(): string
    {
        return InvoiceAuditsTable::actionColor((string) $this->getRecord()->action);
    }
}
