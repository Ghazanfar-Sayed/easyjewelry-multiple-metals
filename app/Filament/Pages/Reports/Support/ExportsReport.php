<?php

namespace App\Filament\Pages\Reports\Support;

use App\Services\ChangeLog;
use App\Services\Reports\ReportFile;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Support\Str;
use Livewire\Drawer\Utils;
use Livewire\Mechanisms\ExtendBlade\ExtendBlade;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Export" header action of the panel report pages (FTA plan R1.8; QuickBooks: every report exports
 * to Excel and PDF): Excel (.xlsx), CSV or PDF of exactly what the page shows with its current filters —
 * a table page's visible columns and every row (TableExport); a page laid out with its own tables
 * (Trial Balance, Assets & Liabilities, …) the tables it prints (HtmlTables); or the sheets a page builds
 * itself in exportSheets() (General Ledger, VAT Return). The file carries the company, TRN, report, period and when it was made
 * (ReportFile), is logged in the System Audit Log with its SHA-256 (ChangeLog::exported) and is only
 * handed to a user who may open the page (canAccess()).
 */
trait ExportsReport
{
    protected function exportAction(): ActionGroup
    {
        $item = fn (string $format, string $label): Action => Action::make('export'.ucfirst($format))
            ->label($label)
            ->icon(match ($format) {
                'pdf' => Heroicon::OutlinedDocumentText,
                'csv' => Heroicon::OutlinedDocument,
                default => Heroicon::OutlinedTableCells,
            })
            ->authorize(fn (): bool => static::canAccess())
            ->action(fn (): StreamedResponse => $this->exportReport($format));

        return ActionGroup::make(array_map(fn (string $format): Action => $item($format, ReportFile::FORMATS[$format]), $this->exportFormats()))
            ->label('Export')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->button();
    }

    /** @return list<string> the formats of the Export button (ReportFile::FORMATS) */
    protected function exportFormats(): array
    {
        return array_keys(ReportFile::FORMATS);
    }

    /** The report as a file, logged, for a user who may open this page. */
    protected function exportReport(string $format): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        $format = ReportFile::format($format);
        $title = $this->exportTitle();
        $period = $this->exportPeriod();
        [$name, $type, $content] = app(ReportFile::class)->document($format, $title, $period, $this->exportSheets(),
            Str::slug($title, '_').'_'.date('Ymd_His'));

        ChangeLog::exported('Report', $title.' ('.$period.') as '.strtoupper($format), hash('sha256', $content));

        return response()->streamDownload(fn () => print ($content), $name, ['Content-Type' => $type]);
    }

    /**
     * The sheets of the file: by default the page's Filament table as it is shown, or else the tables
     * its view prints. A page whose view cannot be read that way returns its own.
     *
     * @return list<array{title: string, headers: list<string>, rows: list<list<mixed>>}>
     */
    protected function exportSheets(): array
    {
        if ($this instanceof HasTable) {
            return [TableExport::sheet($this, $this->exportTitle())];
        }

        return [HtmlTables::sheet($this->renderedPage(), $this->exportTitle())];
    }

    /**
     * The names of the table's columns shown now: the user's choice in the table's Columns menu, for a page that
     * builds its own sheets with the same columns.
     *
     * @return list<string>
     */
    protected function shownTableColumns(): array
    {
        return array_values(array_map(fn (Column $column): string => $column->getName(), $this->getTable()->getVisibleColumns()));
    }

    /**
     * The page as it is shown now (its Blade view, rendered bound to this component the way Livewire
     * renders it), for HtmlTables.
     */
    protected function renderedPage(): string
    {
        $blade = app(ExtendBlade::class);
        $blade->startLivewireRendering($this);
        $revertA = Utils::shareWithViews('__livewire', $this);
        $revertB = Utils::shareWithViews('_instance', $this);
        try {
            return view($this->getView(), $this->getViewData())->render();
        } finally {
            $revertA();
            $revertB();
            $blade->endLivewireRendering();
        }
    }

    /** The report's name in the file (a statement adds whose it is). */
    protected function exportTitle(): string
    {
        return (string) $this->getTitle();
    }

    /**
     * The period the file covers: the range the page works out (range() / period() of the date-macro
     * pages, fromDate() / toDate() of the sales and purchase reports), else its From / To filter.
     */
    protected function exportPeriod(): string
    {
        $day = fn ($v): ?string => is_string($v) && $v !== '' && ! str_starts_with($v, '1970-01-01') ? substr($v, 0, 10) : null;

        foreach (['range', 'period'] as $method) {
            if (method_exists($this, $method) && (new \ReflectionMethod($this, $method))->getNumberOfRequiredParameters() === 0) {
                $range = $this->{$method}();
                if (is_array($range) && count($range) === 2) {
                    return ReportFile::periodLabel($day($range[0] ?? null), $day($range[1] ?? null));
                }
            }
        }
        if (method_exists($this, 'fromDate') && method_exists($this, 'toDate')) {
            return ReportFile::periodLabel($day($this->fromDate()), $day($this->toDate()));
        }

        $value = function (string $key): ?string {
            $v = (property_exists($this, 'filters') && is_array($this->filters ?? null) ? ($this->filters[$key] ?? null) : null)
                ?? (property_exists($this, $key) ? $this->{$key} : null);

            return is_string($v) && $v !== '' ? substr($v, 0, 10) : null;
        };

        return ReportFile::periodLabel($value('fromdate'), $value('todate'));
    }
}
