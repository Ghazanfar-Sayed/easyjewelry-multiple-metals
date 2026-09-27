<?php

namespace App\Filament\Resources\Schemes\Pages;

use App\Filament\Resources\Schemes\Actions\ParticipantActions;
use App\Filament\Resources\Schemes\SchemeResource;
use App\Filament\Resources\Support\LegacyList;
use App\Filament\Support\LegacyActions;
use App\Models\SchemeDetail;
use App\Services\Deletion\LegacyDeleter;
use App\Support\Legacy;
use Filament\Actions\Action;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * schemeparticipants.php?id=: the participants of one scheme with their paid
 * totals, Add Participant (disabled when maxparticipants is reached), Add Payment /
 * Close / Open (schemeparticipantdetail.php) and delete (ajaxdelete 27, disabled
 * once the participant paid anything or for role 2).
 */
class SchemeParticipants extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    protected static string $resource = SchemeResource::class;

    protected static ?string $title = 'Scheme Participants';

    protected string $view = 'filament.pages.table-page';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        // legacy: validatepermission($pdo, $sessionbranch, $rowscheme->branch)
        validatepermission(Legacy::sessionBranch(), $this->record->branch);
    }

    public function getBreadcrumb(): string
    {
        return 'Participants';
    }

    public function getSubheading(): ?string
    {
        $scheme = $this->getRecord();

        return $scheme->name.' : '.fetchschemeparticipant($scheme->id).' / '.$scheme->maxparticipants.' participants';
    }

    protected function getHeaderActions(): array
    {
        return [
            ParticipantActions::addParticipant($this->getRecord()),
            Action::make('back')
                ->label('View Schemes')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->url(SchemeResource::getUrl('index')),
        ];
    }

    public function table(Table $table): Table
    {
        $amountAccuracy = (int) cfg('amount_accuracy');
        $currency = (string) fetchcurrencyabb(1);
        $scheme = $this->getRecord();
        $deleteLocked = fn (SchemeDetail $record) => ParticipantActions::paid($record) > 0 || Legacy::role() === 2;

        return $table
            ->query(fn () => SchemeDetail::query()->where('scheme_id', $scheme->id))
            ->defaultSort('count_id')
            ->striped()
            ->paginated(false)
            ->description(function () use ($scheme, $amountAccuracy, $currency) {
                $total = 0.0;
                foreach (SchemeDetail::query()->where('scheme_id', $scheme->id)->get() as $participant) {
                    $total += ParticipantActions::paid($participant);
                }

                return new HtmlString('Total paid: <b>'.number_format($total, $amountAccuracy).' '.e($currency).'</b>');
            })
            ->columns([
                TextColumn::make('count_id')->label('ID')->weight('bold'),
                LegacyList::partyColumn()->weight('bold'),
                TextColumn::make('paid')->label('Amount')->html()
                    ->state(fn (SchemeDetail $record) => LegacyList::amount(ParticipantActions::paid($record), $amountAccuracy, $currency)),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => (int) $state === 1 ? 'Closed' : 'Open')
                    ->color(fn ($state) => (int) $state === 1 ? 'danger' : 'success'),
            ])
            ->recordActions([
                Action::make('view')
                    ->label('View')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('info')
                    ->url(fn (SchemeDetail $record) => SchemeResource::getUrl('participant', ['record' => $scheme, 'participant' => $record->id])),
                ParticipantActions::addPayment($scheme),
                ParticipantActions::close($scheme),
                ParticipantActions::reopen(),
                LegacyActions::deleteAction(LegacyDeleter::SCHEME_PARTICIPANT, 'participant')
                    ->disabled($deleteLocked)
                    ->tooltip(fn (SchemeDetail $record) => $deleteLocked($record) ? 'Participants with payments cannot be deleted' : null),
            ]);
    }
}
