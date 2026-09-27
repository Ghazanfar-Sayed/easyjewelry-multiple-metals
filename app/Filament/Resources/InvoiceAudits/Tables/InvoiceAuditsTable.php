<?php

namespace App\Filament\Resources\InvoiceAudits\Tables;

use App\Models\InvoiceAudit;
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
use Illuminate\Support\Facades\DB;

class InvoiceAuditsTable
{
    public const ACTIONS = ['Added' => 'Added', 'Edited' => 'Edited', 'Deleted' => 'Deleted', 'Printed' => 'Printed'];

    public static function actionColor(string $action): string
    {
        return match ($action) {
            'Added' => 'success',
            'Edited' => 'warning',
            'Deleted' => 'danger',
            default => 'gray',
        };
    }

    public static function configure(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy', 2);

        return $table
            ->defaultSort('event_at', 'desc')
            ->striped()
            ->columns([
                TextColumn::make('event_at')->label('When')->dateTime('d/M/Y H:i')->sortable(),
                TextColumn::make('invoice_id')->label('Invoice #')->sortable()->searchable()->weight('bold'),
                TextColumn::make('action')->label('Action')->badge()->color(fn (string $state) => self::actionColor($state)),
                TextColumn::make('user_id')->label('User')->state(fn (InvoiceAudit $record) => InvoiceAuditService::userName($record->user_id)),
                TextColumn::make('branch')->label('Branch')->state(fn (InvoiceAudit $record) => fetchbranchname($record->branch) ?? '-'),
                TextColumn::make('invoice_date')->label('Invoice date')->date('d/M/Y'),
                TextColumn::make('invoicerefnumber')->label('Reference')->searchable()->placeholder('-'),
                TextColumn::make('party_name')->label('Customer')->searchable()->limit(30),
                TextColumn::make('total')->label('Total')
                    ->state(fn (InvoiceAudit $record) => number_format((float) $record->total, $amountAccuracy).' '.$record->currency_abb)
                    ->alignEnd(),
                TextColumn::make('summary')->label('Summary')->limit(70)->tooltip(fn (InvoiceAudit $record) => $record->summary)->wrap(),
            ])
            ->filters([
                Filter::make('invoice_id')
                    ->schema([TextInput::make('invoice_id')->label('Invoice #')->numeric()])
                    ->query(fn (Builder $query, array $data) => $query->when($data['invoice_id'] ?? null, fn ($q, $id) => $q->where('invoice_id', (int) $id)))
                    ->indicateUsing(fn (array $data) => ($data['invoice_id'] ?? null) ? 'Invoice #'.$data['invoice_id'] : null),
                SelectFilter::make('action')->options(self::ACTIONS),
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
                Action::make('invoice')
                    ->label('Invoice')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('gray')
                    ->url(fn (InvoiceAudit $record) => url('/invoice?id='.$record->invoice_id), shouldOpenInNewTab: true)
                    ->visible(fn (InvoiceAudit $record) => DB::table('tbl_invoice')->where('id', $record->invoice_id)->exists()),
            ]);
    }
}
