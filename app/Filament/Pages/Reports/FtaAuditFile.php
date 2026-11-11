<?php

namespace App\Filament\Pages\Reports;

use App\Services\FafExportService;
use App\Support\LegacyAccess;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * "VAT Reports > FTA Audit File" (FTA plan F15): the period's FAF — what it holds, the self-check and
 * the download (served by the classic /ftaauditfile, which keeps a copy and its SHA-256).
 */
class FtaAuditFile extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'VAT Reports';

    protected static ?string $navigationLabel = 'FTA Audit File';

    protected static ?string $title = 'FTA Audit File';

    protected static ?int $navigationSort = 31;

    protected static ?string $slug = 'reports/fta-audit-file';

    protected string $view = 'filament.pages.reports.fta-audit-file';

    #[Url]
    public ?string $fromdate = null;

    #[Url]
    public ?string $todate = null;

    /** @var array{0: array, 1: list<string>}|null */
    private ?array $built = null;

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('vatreport');
    }

    public function mount(): void
    {
        $this->fromdate ??= date('Y-01-01');
        $this->todate ??= date('Y-m-d');
    }

    /** @return array{0: array, 1: list<string>} the file's data and the self-check's problems */
    public function faf(): array
    {
        if ($this->built === null) {
            $service = app(FafExportService::class);
            $data = $service->build((string) $this->fromdate, (string) $this->todate);
            $this->built = [$data, $service->check($data)];
        }

        return $this->built;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download FAF (.csv)')
                ->icon('heroicon-o-arrow-down-tray')
                ->url(fn (): string => url('/ftaauditfile?fromdate='.$this->fromdate.'&todate='.$this->todate.'&download=1'))
                ->disabled(fn (): bool => $this->faf()[1] !== []),
        ];
    }
}
