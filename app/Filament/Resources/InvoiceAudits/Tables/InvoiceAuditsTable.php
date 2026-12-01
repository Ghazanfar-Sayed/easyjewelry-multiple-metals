<?php

namespace App\Filament\Resources\InvoiceAudits\Tables;

use App\Services\InvoiceAuditService;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Audit log table. SalesReturnAuditsTable reuses it by overriding the constants
 * (service = which audit table/columns, DOC_URL = the print page of a document).
 */
class InvoiceAuditsTable
{
    public const ACTIONS = ['Added' => 'Added', 'Edited' => 'Edited', 'Deleted' => 'Deleted', 'Voided' => 'Voided', 'Printed' => 'Printed', 'Posted' => 'Posted', 'E-invoice matched' => 'E-invoice matched', 'E-invoice unmatched' => 'E-invoice unmatched'];

    public const SERVICE = InvoiceAuditService::class;

    /** Print page of a document (id appended); null when the document has none. */
    public const DOC_URL = '/admin/print/invoice/';

    public const DOC_TABLE = 'tbl_invoice';

    public static function actionColor(string $action): string
    {
        return match ($action) {
            'Added' => 'success',
            'Edited' => 'warning',
            'Deleted', 'Voided' => 'danger',
            'Posted' => 'primary', // e-invoicing register: posted, final
            'E-invoice matched' => 'info', // e-invoicing W3: linked to the supplier's received e-invoice
            default => 'gray',
        };
    }

    public static function configure(Table $table): Table
    {
        $service = static::SERVICE;
        $noun = $service::NOUN;
        $idColumn = $service::DOC_ID_COLUMN;

        return $table
            ->defaultSort('event_at', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('event_at')->label('When')->dateTime('d/M/Y H:i')->sortable(),
                TextColumn::make($idColumn)->label($noun.' #')->sortable()->searchable()->weight('bold'),
                TextColumn::make('action')->label('Action')->badge()->color(fn (string $state) => static::actionColor($state)),
                TextColumn::make('user_id')->label('User')->state(fn (Model $record) => $service::userName($record->user_id)),
                TextColumn::make('branch')->label('Branch')->state(fn (Model $record) => fetchbranchname($record->branch) ?? '-')->visible($service::BRANCH_SCOPED),
                TextColumn::make($service::DOC_DATE_COLUMN)->label($noun.' date')->date('d/M/Y')->visible($service::HAS_DOC_DATE),
                TextColumn::make($service::DOC_REF_COLUMN)->label('Reference')->searchable()->placeholder('-'),
                TextColumn::make('party_name')->label($service::PARTY_LABEL)->searchable()->limit(30),
                TextColumn::make('total')->label($service::TOTAL_LABEL)
                    ->state(fn (Model $record) => $service::displayValue($record->total ?? 0, $service::TOTAL_TYPE).' '.$record->currency_abb)
                    ->alignEnd(),
                TextColumn::make('summary')->label('Summary')->limit(70)->tooltip(fn (Model $record) => $record->summary)->wrap(),
            ])
            ->filters([
                Filter::make($idColumn)
                    ->schema([TextInput::make($idColumn)->label($noun.' #')->numeric()])
                    ->query(fn (Builder $query, array $data) => $query->when($data[$idColumn] ?? null, fn ($q, $id) => $q->where($idColumn, (int) $id)))
                    ->indicateUsing(fn (array $data) => ($data[$idColumn] ?? null) ? $noun.' #'.$data[$idColumn] : null),
                SelectFilter::make('action')->options(array_combine($service::ACTIONS, $service::ACTIONS)),
                SelectFilter::make('user_id')->label('User')
                    ->options(fn () => DB::table('tbl_user')->orderBy('username')->pluck('username', 'userid')->all()),
                Filter::make('event_at')
                    ->schema([
                        DatePicker::make('from')->native(false)->displayFormat('d/m/Y'),
                        DatePicker::make('to')->native(false)->displayFormat('d/m/Y'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->where('event_at', '>=', $d.' 00:00:00'))
                        ->when($data['to'] ?? null, fn ($q, $d) => $q->where('event_at', '<=', $d.' 23:59:59'))),
            ])
            ->recordActions([
                ViewAction::make()->label('Details'),
                Action::make('document')
                    ->label($noun)
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (Model $record) => url(static::DOC_URL.$record->{$idColumn}), shouldOpenInNewTab: true)
                    ->visible(fn (Model $record) => static::DOC_URL !== null && DB::table(static::DOC_TABLE)->where('id', $record->{$idColumn})->exists()),
            ]);
    }
}
