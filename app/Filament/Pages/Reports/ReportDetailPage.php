<?php

namespace App\Filament\Pages\Reports;

use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Livewire\Attributes\Url;

/**
 * Base class of the eight legacy "…detail.php" report drill-downs
 * (salesreportbybranchdetail.php … purchasereportbypurchaserdetail.php).
 *
 * They are opened from a row of the matching tab with ?id=<id> plus the date
 * range, so they carry no sidebar entry; the tab bar of the parent report page
 * is rendered here too, which keeps the other reports reachable for a
 * branch-restricted user (his "By Branch" tab always lands on his own detail
 * page, exactly like the legacy list page redirected him).
 */
abstract class ReportDetailPage extends TabbedReportPage
{
    protected static bool $shouldRegisterNavigation = false;

    /** ?id= of the legacy detail page. */
    #[Url(as: 'id')]
    public ?int $recordId = null;

    /** The tab of the parent report this page drills into. */
    protected static string $detailTab = '';

    public function currentTab(): string
    {
        return static::$detailTab;
    }

    public function mount(): void
    {
        // The legacy links were "?id=<id>&fromdate=dd/mm/yyyy&todate=dd/mm/yyyy";
        // ?filters[fromdate]= (what the Filament pages link with) wins when present.
        if (blank($this->filters)) {
            $this->filters = array_filter([
                'fromdate' => todbdate(request()->query('fromdate'), null),
                'todate' => todbdate(request()->query('todate'), null),
            ], fn ($value) => $value !== null);
        }

        parent::mount();

        $this->loadRecord();
    }

    /** Load the branch / item / party / user row and run the legacy validatepermission(). */
    abstract protected function loadRecord(): void;

    /** Print, plus a "back to the list" button the legacy page did not have. */
    protected function getHeaderActions(): array
    {
        /** @var class-string<TabbedReportPage> $owner */
        $owner = static::tabsPage();

        return [
            $this->printAction(),
            $this->exportAction(),
            Action::make('back')
                ->label($owner::getNavigationLabel())
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(fn (): string => $owner::getUrl().'?'.http_build_query(
                    ['tab' => static::$detailTab] + $this->filterQuery()
                )),
        ];
    }

    /** The Print action needs the ?id= of the drill-down as well. */
    protected function extraPrintQuery(): array
    {
        return parent::extraPrintQuery() + ['id' => $this->recordId];
    }

    /** The two legacy date inputs; a detail page never had another filter. */
    protected function filterComponents(): array
    {
        return [self::fromDatePicker(), self::toDatePicker()];
    }

    // ---------------------------------------------------------------- shared cells

    /** The red bold Date & Time cell every detail list starts with (report_datetime()). */
    public static function legacyDate(?string $date, ?string $createdAt = null): string
    {
        return self::bold(e(report_datetime($date, $createdAt)));
    }

    /** <font color='red'>Unfix</font> / <font color='green'>Fix</font> of the legacy pages. */
    public static function typeLabel(int|string|null $type): string
    {
        return match ((int) $type) {
            1 => 'Unfix',
            2 => 'Fix',
            default => '',
        };
    }

    public static function typeColumn(): TextColumn
    {
        return TextColumn::make('type')
            ->label('Type')
            ->badge()
            ->color(fn (array $record): string => match ((int) ($record['_type'] ?? 0)) {
                1 => 'danger',
                2 => 'success',
                default => 'gray',
            });
    }
}
