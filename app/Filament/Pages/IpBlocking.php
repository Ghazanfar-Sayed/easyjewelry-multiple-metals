<?php

namespace App\Filament\Pages;

use App\Models\IpRule;
use App\Services\IpBlocking\Countries;
use App\Services\IpBlocking\CountryLookup;
use App\Services\IpBlocking\IpBlocker;
use App\Services\IpBlocking\IpRuleRejected;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * IP Blocking (port-era, twin of the classic /ipblocking, App\Http\Controllers\Pages\IpblockingController):
 * Block / Allow rules for single IPs, ranges and countries, the "when the country lookup fails"
 * choice and the recent blocked attempts. Every change goes through IpBlocker (validation +
 * lock-out guard). Admin only: "ipblocking" is in no role's allowedurls.
 */
class IpBlocking extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = null; // group carries the icon (legacy sidebar style)

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'IP Blocking';

    protected static ?string $title = 'IP Blocking';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'ip-blocking';

    protected string $view = 'filament.pages.ip-blocking';

    public static function canAccess(): bool
    {
        return LegacyAccess::allows('ipblocking');
    }

    protected function getViewData(): array
    {
        $ip = $this->ip();

        return [
            'myIp' => $ip,
            'myCountry' => app(CountryLookup::class)->country($ip),
            'myDecision' => app(IpBlocker::class)->decide($ip),
            'provider' => CountryLookup::provider(),
            'enabled' => (bool) config('ipblocking.enabled', true),
            'allowOnly' => IpRule::query()->where('active', true)->where('action', IpRule::ALLOW)->exists(),
            'attempts' => DB::table('tbl_ip_block_log')->orderByDesc('id')->limit(100)->get(),
            'blockedIps' => IpRule::query()->where('type', IpRule::TYPE_IP)->pluck('value')->all(),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => IpRule::query())
            ->defaultSort('id')
            ->striped()
            ->heading('Rules')
            ->emptyStateHeading('No rules yet')
            ->emptyStateDescription('Everybody can open the site.')
            ->columns([
                TextColumn::make('id')->label('#')->sortable(),
                TextColumn::make('action')->label('Action')->badge()
                    ->formatStateUsing(fn (string $state) => IpRule::ACTIONS[$state] ?? $state)
                    ->color(fn (string $state) => $state === IpRule::BLOCK ? 'danger' : 'success'),
                TextColumn::make('type')->label('Type')
                    ->formatStateUsing(fn (string $state) => IpRule::TYPES[$state] ?? $state),
                TextColumn::make('value')->label('Value')->searchable()->fontFamily('mono')
                    ->state(fn (IpRule $record) => $record->label()),
                TextColumn::make('note')->label('Note')->wrap()->searchable(),
                TextColumn::make('hits')->label('Hits')->alignEnd()->sortable(),
                TextColumn::make('last_hit_at')->label('Last hit')->dateTime('d-m-Y H:i')->sortable(),
                IconColumn::make('active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('action')->options(IpRule::ACTIONS),
                SelectFilter::make('type')->options(IpRule::TYPES),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->modalHeading(fn (IpRule $record) => 'Edit rule #'.$record->id)
                    ->modalSubmitActionLabel('Save')
                    ->fillForm(fn (IpRule $record): array => [
                        'action' => $record->action,
                        'type' => $record->type,
                        'value' => $record->type === IpRule::TYPE_COUNTRY ? '' : $record->value,
                        'country' => $record->type === IpRule::TYPE_COUNTRY ? $record->value : null,
                        'note' => $record->note,
                        'active' => $record->active,
                    ])
                    ->schema(fn () => $this->ruleSchema())
                    ->action(fn (array $data, IpRule $record, Action $action) => $this->saveRule($record, $data, $action)),
                Action::make('toggle')
                    ->label(fn (IpRule $record) => $record->active ? 'Deactivate' : 'Activate')
                    ->icon(fn (IpRule $record) => $record->active ? Heroicon::OutlinedPause : Heroicon::OutlinedPlay)
                    ->color('warning')
                    ->action(fn (IpRule $record) => $this->attempt(
                        fn () => app(IpBlocker::class)->toggle($record, $this->ip()),
                        fn (IpRule $rule) => $rule->label().' is now '.($rule->active ? 'active' : 'inactive'),
                    )),
                Action::make('delete')
                    ->label('Delete')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (IpRule $record) => 'Delete the rule for '.$record->label().'?')
                    ->modalSubmitActionLabel('Delete')
                    ->action(fn (IpRule $record) => $this->attempt(
                        function () use ($record) {
                            app(IpBlocker::class)->delete($record, $this->ip());

                            return $record;
                        },
                        fn (IpRule $rule) => 'Rule deleted: '.$rule->label(),
                    )),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')
                ->label('Add rule')
                ->icon(Heroicon::OutlinedPlus)
                ->modalHeading('Add rule')
                ->modalSubmitActionLabel('Add')
                ->fillForm(['action' => IpRule::BLOCK, 'type' => IpRule::TYPE_IP, 'active' => true])
                ->schema(fn () => $this->ruleSchema())
                ->action(fn (array $data, Action $action) => $this->saveRule(null, $data, $action)),

            Action::make('settings')
                ->label('When lookup fails')
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->color('gray')
                ->modalHeading('When the country lookup fails')
                ->modalDescription(fn () => 'Countries are looked up online ('.CountryLookup::provider().') and remembered for '
                    .(int) config('ipblocking.cache_days', 7).' days per IP. This only matters while country rules exist.')
                ->modalSubmitActionLabel('Save')
                ->fillForm(fn () => ['lookup_fail' => app(IpBlocker::class)->failBlocks() ? 'block' : 'allow'])
                ->schema([
                    Radio::make('lookup_fail')->hiddenLabel()->required()
                        ->options(['allow' => 'Let the visitor in', 'block' => 'Refuse the visitor']),
                ])
                ->action(function (array $data): void {
                    app(IpBlocker::class)->setFailBlocks(($data['lookup_fail'] ?? 'allow') === 'block');
                    Notification::make()->success()->title('Settings saved')->send();
                }),
        ];
    }

    /** "Block IP" on a row of the recent blocked attempts. */
    public function blockIp(string $ip): void
    {
        $this->attempt(
            fn () => app(IpBlocker::class)->save(null, [
                'action' => IpRule::BLOCK, 'type' => IpRule::TYPE_IP, 'value' => $ip, 'note' => 'Blocked from the attempts list',
            ], $this->ip(), Legacy::userId()),
            fn (IpRule $rule) => 'Rule added: Block '.$rule->label(),
        );
    }

    /** @return array<\Filament\Schemas\Components\Component|\Filament\Forms\Components\Field> */
    protected function ruleSchema(): array
    {
        return [
            Select::make('action')->label('Action')->options(IpRule::ACTIONS)->required()->native(false)->selectablePlaceholder(false),
            Select::make('type')->label('Type')->options(IpRule::TYPES)->required()->live()->native(false)->selectablePlaceholder(false),
            TextInput::make('value')
                ->label(fn (Get $get) => $get('type') === IpRule::TYPE_RANGE ? 'IP range' : 'IP address')
                ->helperText(fn (Get $get) => $get('type') === IpRule::TYPE_RANGE
                    ? 'CIDR (203.0.113.0/24) or start-end (10.0.0.1-10.0.0.50)'
                    : 'IPv4 or IPv6, e.g. 203.0.113.7 or 2001:db8::1')
                ->maxLength(100)
                ->required(fn (Get $get) => $get('type') !== IpRule::TYPE_COUNTRY)
                ->visible(fn (Get $get) => $get('type') !== IpRule::TYPE_COUNTRY),
            Select::make('country')->label('Country')
                ->options(collect(Countries::ALL)->mapWithKeys(fn ($name, $code) => [$code => $name.' ('.$code.')'])->all())
                ->searchable()
                ->required(fn (Get $get) => $get('type') === IpRule::TYPE_COUNTRY)
                ->visible(fn (Get $get) => $get('type') === IpRule::TYPE_COUNTRY),
            TextInput::make('note')->label('Note')->placeholder('Why (optional)')->maxLength(250),
            Toggle::make('active')->label('Active')->default(true),
        ];
    }

    protected function saveRule(?IpRule $rule, array $data, Action $action): void
    {
        $type = (string) ($data['type'] ?? '');
        $saved = $this->attempt(
            fn () => app(IpBlocker::class)->save($rule, [
                'action' => (string) ($data['action'] ?? ''),
                'type' => $type,
                'value' => (string) ($type === IpRule::TYPE_COUNTRY ? ($data['country'] ?? '') : ($data['value'] ?? '')),
                'note' => (string) ($data['note'] ?? ''),
                'active' => (bool) ($data['active'] ?? true),
            ], $this->ip(), Legacy::userId()),
            fn (IpRule $r) => ($rule ? 'Rule updated: ' : 'Rule added: ').IpRule::ACTIONS[$r->action].' '.$r->label(),
        );

        if (! $saved) {
            $action->halt(); // keep the modal open with what was typed
        }
    }

    /**
     * Run a rule change; a refusal (IpRuleRejected) becomes a red notification.
     *
     * @param  callable(): IpRule  $change
     * @param  callable(IpRule): string  $message
     */
    protected function attempt(callable $change, callable $message): bool
    {
        try {
            $rule = $change();
        } catch (IpRuleRejected $e) {
            Notification::make()->danger()->title('Not saved')->body($e->getMessage())->persistent()->send();

            return false;
        }

        Notification::make()->success()->title($message($rule))->send();

        return true;
    }

    protected function ip(): string
    {
        return (string) request()->ip();
    }
}
