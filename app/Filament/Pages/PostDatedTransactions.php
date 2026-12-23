<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Reports\ReportPage;
use App\Filament\Pages\Reports\Support\PaginatesRowArrays;
use App\Filament\Resources\MetalRevaluations\MetalRevaluationResource;
use App\Filament\Resources\PurchaseFixings\PurchaseFixingResource;
use App\Services\HomeDashboard;
use App\Services\PostDatedTransactions as PostDated;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Post Dated Transactions (/admin/post-dated-transactions), the tab next to Home and Insights: every
 * document due after today, the soonest first (App\Services\PostDatedTransactions, shared with the
 * Classic /postdatedtransactions). Reached from the tabs only, like Insights.
 */
class PostDatedTransactions extends ReportPage
{
    use PaginatesRowArrays;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Post Dated Transactions';

    protected static ?string $slug = 'post-dated-transactions';

    /** criteria + search() of the applied filters, built once per request. */
    protected ?array $result = null;

    public static function canAccess(): bool
    {
        return PostDated::visible();
    }

    protected function filterComponents(): array
    {
        return [
            FindTransactions::partySelect(),
            Select::make('types')
                ->label('Document types')
                ->multiple()
                ->placeholder('All')
                ->options(fn () => PostDated::types()),
            Select::make('within')
                ->label('Due')
                ->options(PostDated::WITHIN)
                ->placeholder('Any date after today'),
            // only a user who sees every branch may pick one (legacy rule)
            Select::make('branch')
                ->label('Branch')
                ->options(fn () => HomeDashboard::branchOptions())
                ->placeholder('All')
                ->visible(fn () => HomeDashboard::canPickBranch()),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('home.tabs')->viewData([
                'active' => 'postdated',
                'homeUrl' => Home::getUrl(),
                'insightsUrl' => Insights::canAccess() ? Insights::getUrl() : null,
                'postDatedUrl' => static::getUrl(),
            ]),
            EmbeddedSchema::make('filtersForm'),
            Section::make('Only the first '.number_format(PostDated::MAX_ROWS).' documents are listed')
                ->description('Narrow the due date or the document types to see the rest.')
                ->visible(fn () => $this->result()['truncated']),
            EmbeddedTable::make(),
        ]);
    }

    /** @return array{criteria: array<string, mixed>, rows: array<int, object>, truncated: bool} */
    public function result(): array
    {
        if ($this->result !== null) {
            return $this->result;
        }

        $criteria = PostDated::criteria($this->filters ?? []);

        return $this->result = ['criteria' => $criteria] + app(PostDated::class)->search($criteria);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function ($page, $recordsPerPage) {
                $paginator = $this->paginateRows($this->result()['rows'], $page, $recordsPerPage);

                // names, references and figures are read for the shown page only
                return new LengthAwarePaginator(
                    app(PostDated::class)->present($paginator->items()),
                    $paginator->total(),
                    $paginator->perPage(),
                    $paginator->currentPage(),
                    ['pageName' => $this->getTablePaginationPageName()],
                );
            })
            ->paginated(self::PAGE_OPTIONS)
            ->defaultPaginationPageOption(self::DEFAULT_PAGE_OPTION)
            ->striped()
            ->description('Every PDC whose cheque date is after today, and every other document dated after today. An ordinary cheque is not listed. The soonest first.')
            ->emptyStateHeading('No post dated transactions')
            ->emptyStateDescription(null)
            ->columns([
                TextColumn::make('date_display')->label('Due Date')->weight('bold')->color('danger')
                    ->description(fn (array $record) => $record['due']),
                TextColumn::make('type')->label('Transaction')->badge()->color(fn (array $record) => $record['color']),
                TextColumn::make('document')
                    ->label('Document')
                    ->weight('bold')
                    ->description(fn (array $record) => $record['reference'] !== '' ? $record['reference'] : null)
                    ->url(fn (array $record) => self::documentUrl($record), shouldOpenInNewTab: true)
                    ->color(fn (array $record) => self::documentUrl($record) ? 'primary' : null),
                TextColumn::make('entry_date')->label('Transaction Date'),
                TextColumn::make('party')->label('Party')->wrap(),
                TextColumn::make('branch')->label('Branch')->weight('bold'),
                TextColumn::make('figure')->label('Figure')->wrap(),
                TextColumn::make('bank')->label('Bank')->wrap(),
                TextColumn::make('cheque')->label('Cheque #'),
                TextColumn::make('note')->label('Note')->wrap()->limit(60),
                TextColumn::make('user')->label('User'),
            ]);
    }

    /** The panel page of a row: the Transaction Search's, plus the two types only this list has. */
    public static function documentUrl(array $row): ?string
    {
        return match ($row['src']) {
            'purchase_fixing' => PurchaseFixingResource::getUrl('view', ['record' => $row['doc_id']]),
            'metal_revaluation' => MetalRevaluationResource::getUrl('view', ['record' => $row['doc_id']]),
            default => FindTransactions::documentUrl($row),
        };
    }
}
